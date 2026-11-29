<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Subscription;
use App\Models\SubscriptionBranchItem;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantVehicleType;
use App\Models\User;
use App\Models\VehicleService;
use App\Models\VehicleType;
use App\Support\RbacCatalog;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TenantProvisioningService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Membuat tenant lengkap beserta role standar, cabang utama, langganan awal,
     * pengaturan jenis kendaraan, dan akun Owner Bengkel.
     *
     * @param  array<string, mixed>  $data
     * @return array{tenant: Tenant, branch: Branch, owner: User, subscription: Subscription}
     */
    public function createTenant(array $data, ?User $actor = null): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            return $this->tenantContext->withoutScope(function () use ($data, $actor): array {
                $trialDays = (int) ($data['trial_days'] ?? config('bms.subscription.default_trial_days', 14));
                $slugBase = Str::slug($data['slug'] ?? $data['name']);
                $slug = $this->uniqueSlug($slugBase);
                $code = strtoupper($data['code'] ?? ('BKL-'.strtoupper(Str::random(5))));

                $status = $data['status'] ?? TenantStatus::Active->value;
                $now = now();

                $tenant = Tenant::query()->create([
                    'code' => $code,
                    'name' => $data['name'],
                    'slug' => $slug,
                    'business_name' => $data['business_name'] ?? $data['name'],
                    'owner_name' => $data['owner_name'],
                    'npwp' => $data['npwp'] ?? null,
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'whatsapp_number' => $data['whatsapp_number'] ?? ($data['phone'] ?? null),
                    'address' => $data['address'] ?? null,
                    'currency' => config('bms.currency', 'IDR'),
                    'tax_percentage' => $data['tax_percentage'] ?? config('bms.default_tax_percentage', 11.00),
                    'timezone' => $data['timezone'] ?? config('bms.default_timezone', 'Asia/Jakarta'),
                    'status' => $status,
                    'trial_started_at' => $now,
                    'trial_ends_at' => $now->copy()->addDays($trialDays),
                    'vehicle_integration_enabled' => (bool) ($data['vehicle_integration_enabled'] ?? true),
                    'settings' => [
                        'allow_readonly_when_expired' => true,
                    ],
                ]);

                $roles = RbacCatalog::provisionTenantRoles($tenant);

                $branch = Branch::withoutTenantScope()->create([
                    'tenant_id' => $tenant->id,
                    'branch_code' => $data['branch_code'] ?? 'PUSAT',
                    'name' => $data['branch_name'] ?? 'Cabang Utama - '.$tenant->name,
                    'phone' => $data['phone'] ?? null,
                    'whatsapp_number' => $data['whatsapp_number'] ?? ($data['phone'] ?? null),
                    'email' => $data['email'],
                    'address' => $data['address'] ?? null,
                    'city' => $data['city'] ?? 'Jakarta',
                    'province' => $data['province'] ?? 'DKI Jakarta',
                    'postal_code' => $data['postal_code'] ?? null,
                    'timezone' => $tenant->timezone,
                    'is_default' => true,
                    'wo_prefix' => 'WO',
                    'invoice_prefix' => 'INV',
                    'status' => 'active',
                ]);

                $owner = User::query()->create([
                    'tenant_id' => $tenant->id,
                    'default_branch_id' => $branch->id,
                    'name' => $data['owner_name'],
                    'email' => $data['owner_email'] ?? $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => Hash::make($data['owner_password'] ?? Str::random(20)),
                    'status' => 'active',
                    'pdp_consent_at' => $now,
                    'email_verified_at' => $now,
                ]);

                $owner->roles()->attach($roles[RoleSlug::Owner->value]->id, [
                    'tenant_id' => $tenant->id,
                ]);

                $owner->branches()->attach($branch->id, [
                    'tenant_id' => $tenant->id,
                    'is_primary' => true,
                ]);

                $plan = isset($data['subscription_plan_id'])
                    ? SubscriptionPlan::query()->findOrFail($data['subscription_plan_id'])
                    : SubscriptionPlan::query()->where('is_active', true)->orderBy('price')->firstOrFail();

                $subStatus = $data['subscription_status'] ?? SubscriptionStatus::Trial->value;
                $endsAt = $subStatus === SubscriptionStatus::Trial->value
                    ? $now->copy()->addDays($plan->trial_days)
                    : ($data['ends_at'] ?? $now->copy()->addMonth());

                $subscription = Subscription::withoutTenantScope()->create([
                    'tenant_id' => $tenant->id,
                    'subscription_plan_id' => $plan->id,
                    'status' => $subStatus,
                    'max_branches_snapshot' => $plan->max_branches,
                    'price_snapshot' => $plan->price,
                    'trial_ends_at' => $subStatus === SubscriptionStatus::Trial->value ? $endsAt : null,
                    'starts_at' => $now,
                    'ends_at' => $endsAt,
                    'grace_ends_at' => $endsAt->copy()->addDays((int) config('bms.subscription.grace_period_days', 7)),
                    'activated_by' => $actor?->id,
                    'activated_at' => $subStatus === SubscriptionStatus::Active->value ? $now : null,
                    'notes' => $data['subscription_notes'] ?? 'Inisialisasi langganan awal tenant.',
                ]);

                SubscriptionBranchItem::withoutTenantScope()->create([
                    'tenant_id' => $tenant->id,
                    'subscription_id' => $subscription->id,
                    'branch_id' => $branch->id,
                    'status' => $subStatus,
                    'starts_at' => $now,
                    'ends_at' => $endsAt,
                    'activated_by' => $actor?->id,
                ]);

                $this->provisionVehicleTypesForTenant($tenant);

                $this->auditLogger->log(
                    action: 'tenant.created',
                    module: 'tenants',
                    entity: $tenant,
                    newValues: [
                        'name' => $tenant->name,
                        'slug' => $tenant->slug,
                        'status' => $tenant->status,
                        'subscription_status' => $subscription->status,
                    ],
                    tenantId: $tenant->id,
                    branchId: $branch->id,
                    actor: $actor ?? $owner,
                );

                return [
                    'tenant' => $tenant,
                    'branch' => $branch,
                    'owner' => $owner,
                    'subscription' => $subscription,
                ];
            });
        });
    }

    public function provisionVehicleTypesForTenant(Tenant $tenant): void
    {
        $vehicleTypes = VehicleType::query()->get();

        foreach ($vehicleTypes as $vt) {
            TenantVehicleType::withoutTenantScope()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'vehicle_type_id' => $vt->id,
                ],
                [
                    'is_enabled' => true,
                    'checklist_config' => $vt->default_checklist_config,
                    'service_interval_km' => $vt->default_service_interval_km,
                    'service_interval_months' => $vt->default_service_interval_months,
                    'settings' => ['reminder_enabled' => true],
                ]
            );

            $defaultServiceMap = [
                'mobil' => ['code' => 'SRV-MBL-01', 'name' => 'Servis Berkala Mobil Ringan', 'duration' => 90, 'price' => 350000],
                'motor' => ['code' => 'SRV-MTR-01', 'name' => 'Servis Berkala & Tune Up Motor', 'duration' => 45, 'price' => 95000],
                'truk' => ['code' => 'SRV-TRK-01', 'name' => 'Inspeksi & Servis Berkala Truk Niaga', 'duration' => 150, 'price' => 650000],
            ];

            if (isset($defaultServiceMap[$vt->code])) {
                $svc = $defaultServiceMap[$vt->code];
                VehicleService::withoutTenantScope()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'code' => $svc['code']],
                    [
                        'vehicle_type_id' => $vt->id,
                        'name' => $svc['name'],
                        'category' => 'Servis Berkala',
                        'standard_duration_minutes' => $svc['duration'],
                        'base_price' => $svc['price'],
                        'is_taxable' => true,
                        'is_active' => true,
                    ]
                );
            }
        }
    }

    private function uniqueSlug(string $base): string
    {
        $slug = $base !== '' ? $base : 'bengkel';
        $candidate = $slug;
        $counter = 1;

        while (Tenant::withTrashed()->where('slug', $candidate)->exists()) {
            $counter++;
            $candidate = "{$slug}-{$counter}";
        }

        return $candidate;
    }
}
