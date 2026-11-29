<?php

use App\Exceptions\TenantIsolationViolationException;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureSubscriptionWritable;
use App\Http\Middleware\EnsureTenantUser;
use App\Http\Middleware\NormalizeIndonesianNumbers;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            CorrelationIdMiddleware::class,
            SecurityHeadersMiddleware::class,
        ]);

        $middleware->web(append: [
            NormalizeIndonesianNumbers::class,
        ]);

        $middleware->alias([
            'tenant.context' => ResolveTenantContext::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'tenant.user' => EnsureTenantUser::class,
            'subscription.writable' => EnsureSubscriptionWritable::class,
            'permission' => CheckPermission::class,
        ]);

        // Wajib: ResolveTenantContext harus dieksekusi SEBELUM SubstituteBindings
        // agar Route Model Binding otomatis tunduk pada TenantScope (fail-closed).
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            ResolveTenantContext::class
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $e): void {
            if ($e instanceof ValidationException || $e instanceof AuthenticationException || $e instanceof AuthorizationException || $e instanceof ModelNotFoundException) {
                return;
            }

            try {
                $req = request();
                $ctx = app(\App\Support\TenantContext::class);
                if ($ctx->hasTenant() && \Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
                    app(\App\Services\AuditLogger::class)->log(
                        action: ($req && ($req->is('api/*') || $req->expectsJson())) ? 'system.api_error' : 'system.app_error',
                        module: 'monitoring',
                        newValues: [
                            'exception' => class_basename($e),
                            'path' => $req?->path(),
                            'method' => $req?->method(),
                        ],
                    );
                }
            } catch (Throwable) {
                // Jangan pernah memicu kegagalan berantai saat pencatatan monitoring
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'VALIDATION_ERROR',
                    'message' => 'Data yang dikirim tidak valid.',
                    'errors' => $e->errors(),
                ], $e->status);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'UNAUTHENTICATED',
                    'message' => 'Sesi autentikasi tidak valid atau telah berakhir.',
                ], 401);
            }

            if ($e instanceof TenantIsolationViolationException || $e instanceof AuthorizationException) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'FORBIDDEN',
                    'message' => $e->getMessage() ?: 'Anda tidak memiliki akses pada sumber daya ini.',
                ], 403);
            }

            if ($e instanceof ModelNotFoundException) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'NOT_FOUND',
                    'message' => 'Data tidak ditemukan.',
                ], 404);
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();

                return response()->json([
                    'success' => false,
                    'error_code' => 'HTTP_'.$status,
                    'message' => $e->getMessage() ?: match ($status) {
                        403 => 'Akses ditolak.',
                        404 => 'Data tidak ditemukan.',
                        429 => 'Terlalu banyak permintaan. Silakan coba beberapa saat lagi.',
                        default => 'Permintaan tidak dapat diproses.',
                    },
                ], $status);
            }

            return null;
        });
    })->create();
