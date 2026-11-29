<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\SubscriptionBranchItem;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBranch(array $data): Branch
    {
        return DB::transaction(function () use ($data): Branch {
            $tenant = $this->tenantContext->tenant();
            $subscription = $tenant?->currentSubscription;

            if ($subscription) {
                $currentBranchCount = Branch::query()->count();
                if ($currentBranchCount >= $subscription->max_branches_snapshot) {
                    throw ValidationException::withMessages([
                        'branch_code' => ["Batas maksimum cabang pada paket langganan Anda ({$subscription->max_branches_snapshot} cabang) telah tercapai. Silakan tingkatkan paket langganan."],
                    ]);
                }
            }

            $isDefault = (bool) ($data['is_default'] ?? false);
            if ($isDefault) {
                Branch::query()->where('is_default', true)->update(['is_default' => false]);
            }

            $branch = Branch::query()->create([
                'branch_code' => strtoupper(trim((string) $data['branch_code'])),
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'whatsapp_number' => $data['whatsapp_number'] ?? ($data['phone'] ?? null),
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'province' => $data['province'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'timezone' => $data['timezone'] ?? ($tenant?->timezone ?? 'Asia/Jakarta'),
                'is_default' => $isDefault,
                'slot_capacity_per_hour' => (int) ($data['slot_capacity_per_hour'] ?? 4),
                'wo_prefix' => $data['wo_prefix'] ?? 'WO',
                'invoice_prefix' => $data['invoice_prefix'] ?? 'INV',
                'status' => $data['status'] ?? 'active',
            ]);

            if ($subscription) {
                SubscriptionBranchItem::query()->create([
                    'tenant_id' => $branch->tenant_id,
                    'subscription_id' => $subscription->id,
                    'branch_id' => $branch->id,
                    'status' => $subscription->status,
                    'starts_at' => now(),
                    'ends_at' => $subscription->ends_at,
                    'activated_by' => $this->tenantContext->user()?->id,
                ]);
            }

            // Jika dibuat oleh Owner, tambahkan pula ke relasi cabang user agar langsung muncul di pemilih
            $actor = $this->tenantContext->user();
            if ($actor) {
                $actor->branches()->syncWithoutDetaching([
                    $branch->id => ['tenant_id' => $branch->tenant_id, 'is_primary' => false],
                ]);
            }

            $this->auditLogger->log(
                action: 'branch.created',
                module: 'branches',
                entity: $branch,
                newValues: $branch->only(['branch_code', 'name', 'city', 'status', 'is_default']),
                branchId: $branch->id,
            );

            return $branch;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBranch(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data): Branch {
            $oldValues = $branch->only(['branch_code', 'name', 'city', 'timezone', 'status', 'is_default']);

            $makeDefault = (bool) ($data['is_default'] ?? $branch->is_default);
            if ($makeDefault && ! $branch->is_default) {
                Branch::query()->whereKeyNot($branch->id)->update(['is_default' => false]);
            }

            $branch->update([
                'branch_code' => isset($data['branch_code']) ? strtoupper(trim((string) $data['branch_code'])) : $branch->branch_code,
                'name' => $data['name'] ?? $branch->name,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $branch->phone,
                'whatsapp_number' => array_key_exists('whatsapp_number', $data) ? $data['whatsapp_number'] : $branch->whatsapp_number,
                'email' => array_key_exists('email', $data) ? $data['email'] : $branch->email,
                'address' => array_key_exists('address', $data) ? $data['address'] : $branch->address,
                'city' => array_key_exists('city', $data) ? $data['city'] : $branch->city,
                'province' => array_key_exists('province', $data) ? $data['province'] : $branch->province,
                'postal_code' => array_key_exists('postal_code', $data) ? $data['postal_code'] : $branch->postal_code,
                'timezone' => $data['timezone'] ?? $branch->timezone,
                'is_default' => $makeDefault,
                'slot_capacity_per_hour' => isset($data['slot_capacity_per_hour']) ? (int) $data['slot_capacity_per_hour'] : $branch->slot_capacity_per_hour,
                'status' => $data['status'] ?? $branch->status,
            ]);

            $this->auditLogger->log(
                action: 'branch.updated',
                module: 'branches',
                entity: $branch,
                oldValues: $oldValues,
                newValues: $branch->only(['branch_code', 'name', 'city', 'timezone', 'status', 'is_default']),
                branchId: $branch->id,
            );

            return $branch->refresh();
        });
    }

    public function updateStatus(Branch $branch, string $status): Branch
    {
        if ($status !== 'active' && $branch->is_default) {
            throw ValidationException::withMessages([
                'status' => ['Cabang utama (default) tidak dapat dinonaktifkan sebelum menetapkan cabang default lain.'],
            ]);
        }

        $oldStatus = $branch->status;
        $branch->update(['status' => $status]);

        $this->auditLogger->log(
            action: 'branch.status_changed',
            module: 'branches',
            entity: $branch,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $status],
            branchId: $branch->id,
        );

        return $branch;
    }
}
