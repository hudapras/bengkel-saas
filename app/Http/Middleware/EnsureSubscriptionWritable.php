<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionWritable
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Metode baca & ekspor tetap diizinkan selama masa tenggang (read-only mode)
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $tenant = $this->tenantContext->tenant();
        if (! $tenant) {
            return $next($request);
        }

        if (! $tenant->allowsWriteOperations()) {
            $message = 'Masa aktif atau trial langganan bengkel telah berakhir/belum aktif. Pembuatan atau perubahan data baru dibatasi; Anda tetap dapat melihat dan mengekspor data historis.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'SUBSCRIPTION_INACTIVE',
                    'message' => $message,
                ], 403);
            }

            return back()->withErrors(['subscription' => $message]);
        }

        return $next($request);
    }
}
