<?php

namespace App\Services;

use App\Mail\UserInvitationMail;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createUser(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $tenant = $this->tenantContext->tenant();
            $role = Role::query()->forCurrentTenant()->findOrFail($data['role_id']);

            $branchIds = $this->validatedBranchIds($data['branch_ids'] ?? []);
            $defaultBranchId = $data['default_branch_id'] ?? ($branchIds[0] ?? $this->tenantContext->branchId());

            $user = User::query()->create([
                'tenant_id' => $tenant->id,
                'default_branch_id' => $defaultBranchId,
                'customer_id' => $data['customer_id'] ?? null,
                'fleet_company_id' => $data['fleet_company_id'] ?? null,
                'name' => $data['name'],
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make((string) $data['password']),
                'status' => $data['status'] ?? 'active',
                'pdp_consent_at' => now(),
                'email_verified_at' => now(),
            ]);

            $user->roles()->sync([$role->id => ['tenant_id' => $tenant->id]]);
            $this->syncUserBranches($user, $branchIds, $defaultBranchId);

            $this->auditLogger->log(
                action: 'user.created',
                module: 'users',
                entity: $user,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $role->slug,
                    'branch_ids' => $branchIds,
                    'status' => $user->status,
                ],
            );

            return $user->load(['roles', 'branches']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateUser(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $tenant = $this->tenantContext->tenant();
            $oldRole = $user->primaryRole()?->slug;
            $oldValues = [
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'role' => $oldRole,
                'branch_ids' => $user->branches()->pluck('branches.id')->all(),
            ];

            $branchIds = array_key_exists('branch_ids', $data)
                ? $this->validatedBranchIds($data['branch_ids'] ?? [])
                : $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

            $defaultBranchId = $data['default_branch_id']
                ?? ($branchIds[0] ?? $user->default_branch_id);

            $payload = [
                'name' => $data['name'] ?? $user->name,
                'email' => isset($data['email']) ? strtolower(trim((string) $data['email'])) : $user->email,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $user->phone,
                'status' => $data['status'] ?? $user->status,
                'default_branch_id' => $defaultBranchId,
            ];

            if (! empty($data['password'])) {
                $payload['password'] = Hash::make((string) $data['password']);
            }

            $user->update($payload);

            $newRoleSlug = $oldRole;
            if (! empty($data['role_id'])) {
                $role = Role::query()->forCurrentTenant()->findOrFail($data['role_id']);
                $user->roles()->sync([$role->id => ['tenant_id' => $tenant->id]]);
                $user->flushPermissionCache();
                $newRoleSlug = $role->slug;

                if ($oldRole !== $newRoleSlug) {
                    $this->auditLogger->log(
                        action: 'user.role_changed',
                        module: 'users',
                        entity: $user,
                        oldValues: ['role' => $oldRole],
                        newValues: ['role' => $newRoleSlug],
                    );
                }
            }

            if (array_key_exists('branch_ids', $data)) {
                $this->syncUserBranches($user, $branchIds, $defaultBranchId);
            }

            if ($user->status !== 'active') {
                $user->tokens()->delete();
            }

            $this->auditLogger->log(
                action: 'user.updated',
                module: 'users',
                entity: $user,
                oldValues: $oldValues,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->status,
                    'role' => $newRoleSlug,
                    'branch_ids' => $branchIds,
                ],
            );

            return $user->load(['roles', 'branches']);
        });
    }

    /**
     * Nonaktifkan pengguna tanpa menghapus riwayat audit/transaksi.
     */
    public function deactivateUser(User $user): User
    {
        $oldStatus = $user->status;
        $user->update(['status' => 'inactive']);
        $user->tokens()->delete();

        $this->auditLogger->log(
            action: 'user.deactivated',
            module: 'users',
            entity: $user,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => 'inactive'],
        );

        return $user;
    }

    public function resetPassword(User $user, string $newPassword): void
    {
        $user->update(['password' => Hash::make($newPassword)]);
        $user->tokens()->delete();

        $this->auditLogger->log(
            action: 'user.password_reset',
            module: 'users',
            entity: $user,
        );
    }

    /**
     * Mengirim undangan pengguna dengan token sekali pakai bermasa berlaku.
     *
     * @param  array<string, mixed>  $data
     * @return array{invitation: UserInvitation, plain_token: string, accept_url: string}
     */
    public function inviteUser(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $tenant = $this->tenantContext->tenant();
            $actor = $this->tenantContext->user();
            $role = Role::query()->forCurrentTenant()->findOrFail($data['role_id']);
            $branchIds = $this->validatedBranchIds($data['branch_ids'] ?? []);

            $email = strtolower(trim((string) $data['email']));
            if (User::withTrashed()->where('email', $email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['Alamat email tersebut sudah terdaftar di sistem.'],
                ]);
            }

            $plainToken = Str::random(48);
            $tokenHash = hash('sha256', $plainToken);
            $expiryHours = (int) config('bms.invitation_expiry_hours', 72);

            $invitation = UserInvitation::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $data['name'],
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'role_id' => $role->id,
                'branch_ids' => $branchIds,
                'token_hash' => $tokenHash,
                'invited_by' => $actor->id,
                'expires_at' => now()->addHours($expiryHours),
            ]);

            $acceptUrl = route('invitations.show', ['token' => $plainToken]);

            Mail::to($invitation->email)->send(new UserInvitationMail($invitation, $tenant, $acceptUrl));

            $this->auditLogger->log(
                action: 'user.invited',
                module: 'users',
                entity: $invitation,
                newValues: [
                    'email' => $invitation->email,
                    'role' => $role->slug,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                ],
            );

            return [
                'invitation' => $invitation,
                'plain_token' => $plainToken,
                'accept_url' => $acceptUrl,
            ];
        });
    }

    public function acceptInvitation(string $plainToken, string $password): User
    {
        return DB::transaction(function () use ($plainToken, $password): User {
            return $this->tenantContext->withoutScope(function () use ($plainToken, $password): User {
                $tokenHash = hash('sha256', $plainToken);
                $invitation = UserInvitation::withoutTenantScope()
                    ->with('role')
                    ->where('token_hash', $tokenHash)
                    ->lockForUpdate()
                    ->first();

                if (! $invitation) {
                    throw ValidationException::withMessages([
                        'token' => ['Tautan undangan tidak ditemukan atau tidak valid.'],
                    ]);
                }

                if ($invitation->isAccepted()) {
                    throw ValidationException::withMessages([
                        'token' => ['Tautan undangan ini sudah pernah digunakan.'],
                    ]);
                }

                if ($invitation->isExpired()) {
                    throw ValidationException::withMessages([
                        'token' => ['Masa berlaku tautan undangan telah habis. Minta admin mengirim undangan baru.'],
                    ]);
                }

                $branchIds = array_map('intval', $invitation->branch_ids ?? []);
                $defaultBranchId = $branchIds[0]
                    ?? Branch::withoutTenantScope()
                        ->where('tenant_id', $invitation->tenant_id)
                        ->orderByDesc('is_default')
                        ->value('id');

                $user = User::query()->create([
                    'tenant_id' => $invitation->tenant_id,
                    'default_branch_id' => $defaultBranchId,
                    'name' => $invitation->name,
                    'email' => $invitation->email,
                    'phone' => $invitation->phone,
                    'password' => Hash::make($password),
                    'status' => 'active',
                    'pdp_consent_at' => now(),
                    'email_verified_at' => now(),
                ]);

                $user->roles()->attach($invitation->role_id, ['tenant_id' => $invitation->tenant_id]);

                foreach ($branchIds as $idx => $branchId) {
                    $user->branches()->attach($branchId, [
                        'tenant_id' => $invitation->tenant_id,
                        'is_primary' => $idx === 0,
                    ]);
                }

                if ($branchIds === [] && $defaultBranchId) {
                    $user->branches()->attach($defaultBranchId, [
                        'tenant_id' => $invitation->tenant_id,
                        'is_primary' => true,
                    ]);
                }

                $invitation->update([
                    'accepted_at' => now(),
                    'accepted_user_id' => $user->id,
                ]);

                $this->auditLogger->log(
                    action: 'user.invitation_accepted',
                    module: 'users',
                    entity: $user,
                    newValues: ['email' => $user->email, 'invitation_id' => $invitation->id],
                    tenantId: $invitation->tenant_id,
                    branchId: $defaultBranchId,
                    actor: $user,
                );

                return $user;
            });
        });
    }

    /**
     * @param  array<int, int|string>  $rawBranchIds
     * @return list<int>
     */
    private function validatedBranchIds(array $rawBranchIds): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($rawBranchIds))));
        if ($ids === []) {
            return [];
        }

        $validIds = Branch::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($validIds) !== count($ids)) {
            throw ValidationException::withMessages([
                'branch_ids' => ['Terdapat cabang yang tidak valid untuk bengkel Anda.'],
            ]);
        }

        return $validIds;
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function syncUserBranches(User $user, array $branchIds, ?int $defaultBranchId): void
    {
        $syncMap = [];
        foreach ($branchIds as $branchId) {
            $syncMap[$branchId] = [
                'tenant_id' => $user->tenant_id,
                'is_primary' => $defaultBranchId !== null && (int) $branchId === (int) $defaultBranchId,
            ];
        }

        $user->branches()->sync($syncMap);
    }
}
