<?php

namespace App\Services;

use App\Enums\TenantStatus;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
    ) {}

    public function verifyCredentials(string $email, string $password): User
    {
        $user = $this->tenantContext->withoutScope(
            fn () => User::with(['roles.permissions', 'tenant'])->where('email', strtolower(trim($email)))->first()
        );

        if (! $user || ! Hash::check($password, $user->password)) {
            $this->auditLogger->log(
                action: 'auth.login_failed',
                module: 'auth',
                newValues: ['email' => $email],
                tenantId: $user?->tenant_id,
                actor: $user,
            );

            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi yang Anda masukkan salah.'],
            ]);
        }

        if ($user->status !== 'active') {
            $this->auditLogger->log(
                action: 'auth.login_blocked_inactive',
                module: 'auth',
                entity: $user,
                tenantId: $user->tenant_id,
                actor: $user,
            );

            throw ValidationException::withMessages([
                'email' => ['Akun Anda tidak aktif. Silakan hubungi pemilik atau administrator bengkel.'],
            ]);
        }

        if ($user->tenant_id !== null && $user->tenant?->status === TenantStatus::Suspended->value) {
            $this->auditLogger->log(
                action: 'auth.login_blocked_tenant_suspended',
                module: 'auth',
                entity: $user,
                tenantId: $user->tenant_id,
                actor: $user,
            );

            throw ValidationException::withMessages([
                'email' => ['Akses bengkel sedang ditangguhkan oleh administrator platform.'],
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $this->auditLogger->log(
            action: 'auth.login',
            module: 'auth',
            entity: $user,
            tenantId: $user->tenant_id,
            branchId: $user->default_branch_id,
            actor: $user,
        );

        return $user;
    }

    public function logLogout(User $user): void
    {
        $this->auditLogger->log(
            action: 'auth.logout',
            module: 'auth',
            entity: $user,
            tenantId: $user->tenant_id,
            branchId: $user->default_branch_id,
            actor: $user,
        );
    }

    public function changePassword(User $user, string $newPassword): void
    {
        $user->forceFill([
            'password' => Hash::make($newPassword),
        ])->save();

        $this->auditLogger->log(
            action: 'auth.password_changed',
            module: 'auth',
            entity: $user,
            tenantId: $user->tenant_id,
            actor: $user,
        );
    }
}
