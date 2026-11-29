<?php

namespace App\Http\Middleware;

use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();

        try {
            $user = $request->user();

            if (! $user) {
                return $next($request);
            }

            if ($user->status !== 'active') {
                if ($request->hasSession()) {
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                abort(403, 'Akun pengguna tidak aktif atau telah ditangguhkan.');
            }

            $this->tenantContext->setUser($user);

            // Super Admin bekerja pada Platform Scope, tidak tercampur dengan Tenant Scope biasa
            if ($user->isSuperAdmin()) {
                $this->tenantContext->setPlatformScope(true);

                return $next($request);
            }

            if ($user->tenant_id === null) {
                abort(403, 'Identitas tenant pengguna tidak valid.');
            }

            $tenant = $this->tenantContext->withoutScope(
                fn () => Tenant::with('currentSubscription.plan')->find($user->tenant_id)
            );

            if (! $tenant) {
                abort(403, 'Data bengkel (tenant) tidak ditemukan.');
            }

            if ($tenant->status === TenantStatus::Suspended->value) {
                abort(403, 'Akses bengkel sedang ditangguhkan oleh administrator platform.');
            }

            // Tolak percobaan manipulasi tenant_id dari request input
            if ($request->has('tenant_id') && (int) $request->input('tenant_id') !== (int) $tenant->id) {
                abort(403, 'Manipulasi parameter tenant_id ditolak oleh keamanan backend.');
            }

            $this->tenantContext->setTenant($tenant);

            // Resolusi cabang aktif terverifikasi
            $requestedBranchIdentifier = $request->header('X-Branch-ID')
                ?? ($request->hasSession() ? $request->session()->get('active_branch_id') : null);

            $resolvedBranch = null;

            if ($requestedBranchIdentifier !== null && $requestedBranchIdentifier !== '') {
                $candidate = $this->tenantContext->withoutScope(function () use ($requestedBranchIdentifier, $tenant) {
                    return Branch::withoutTenantScope()
                        ->where('tenant_id', $tenant->id)
                        ->where(function ($q) use ($requestedBranchIdentifier): void {
                            if (is_numeric($requestedBranchIdentifier)) {
                                $q->where('id', (int) $requestedBranchIdentifier);
                            } else {
                                $q->where('uuid', (string) $requestedBranchIdentifier);
                            }
                        })
                        ->first();
                });

                if (! $candidate || ! $user->canAccessBranch($candidate)) {
                    // Jika header eksplisit dikirim lewat API ke cabang yang dilarang, tolak dengan 403!
                    if ($request->hasHeader('X-Branch-ID')) {
                        abort(403, 'Anda tidak memiliki hak akses pada cabang yang diminta.');
                    }
                } else {
                    $resolvedBranch = $candidate;
                }
            }

            if (! $resolvedBranch && $user->default_branch_id) {
                $defaultBranch = $this->tenantContext->withoutScope(
                    fn () => Branch::withoutTenantScope()
                        ->where('tenant_id', $tenant->id)
                        ->find($user->default_branch_id)
                );

                if ($defaultBranch && $user->canAccessBranch($defaultBranch)) {
                    $resolvedBranch = $defaultBranch;
                }
            }

            if (! $resolvedBranch) {
                $allowedIds = $this->tenantContext->allowedBranchIds();
                if ($allowedIds !== []) {
                    $resolvedBranch = $this->tenantContext->withoutScope(
                        fn () => Branch::withoutTenantScope()
                            ->where('tenant_id', $tenant->id)
                            ->whereIn('id', $allowedIds)
                            ->orderByDesc('is_default')
                            ->orderBy('id')
                            ->first()
                    );
                }
            }

            $this->tenantContext->setBranch($resolvedBranch);

            if ($resolvedBranch) {
                config(['app.timezone' => $resolvedBranch->timezone ?: $tenant->timezone]);
            }

            return $next($request);
        } finally {
            // Jika berjalan di queue/octane/test beruntun, hindari kebocoran konteks lintas siklus
        }
    }
}
