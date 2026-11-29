<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Autentikasi diperlukan.');
        }

        if ($user->isSuperAdmin()) {
            if (! $request->expectsJson() && ! $request->is('api/*') && $request->isMethod('GET') && $request->path() === 'dashboard') {
                return redirect()->route('platform.dashboard');
            }

            abort(403, 'Super Admin bekerja pada platform scope dan tidak tercampur langsung dengan ruang kerja operasional tenant.');
        }

        if (! $this->tenantContext->hasTenant()) {
            abort(403, 'Konteks tenant tidak ditemukan untuk pengguna ini.');
        }

        return $next($request);
    }
}
