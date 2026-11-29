<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\SubscriptionBranchItem;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Aktivasi atau pembaruan langganan manual oleh Super Admin Platform.
     *
     * @param  array<string, mixed>  $data
     */
    public function activateOrUpdateSubscription(Tenant $tenant, array $data, User $platformAdmin): Subscription
    {
        return DB::transaction(function () use ($tenant, $data, $platformAdmin): Subscription {
            return $this->tenantContext->withoutScope(function () use ($tenant, $data, $platformAdmin): Subscription {
                $plan = SubscriptionPlan::query()->findOrFail($data['subscription_plan_id']);
                $status = $data['status'] ?? SubscriptionStatus::Active->value;
                $durationMonths = (int) ($data['duration_months'] ?? ($plan->billing_cycle === 'yearly' ? 12 : 1));

                $startsAt = isset($data['starts_at']) ? now()->parse($data['starts_at']) : now();
                $endsAt = isset($data['ends_at'])
                    ? now()->parse($data['ends_at'])
                    : ($status === SubscriptionStatus::Trial->value
                        ? $startsAt->copy()->addDays($plan->trial_days)
                        : $startsAt->copy()->addMonths($durationMonths));

                $subscription = Subscription::withoutTenantScope()->create([
                    'tenant_id' => $tenant->id,
                    'subscription_plan_id' => $plan->id,
                    'status' => $status,
                    'max_branches_snapshot' => (int) ($data['max_branches_override'] ?? $plan->max_branches),
                    'price_snapshot' => $plan->price,
                    'trial_ends_at' => $status === SubscriptionStatus::Trial->value ? $endsAt : null,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'grace_ends_at' => $endsAt->copy()->addDays((int) config('bms.subscription.grace_period_days', 7)),
                    'activated_by' => $platformAdmin->id,
                    'activated_at' => now(),
                    'notes' => $data['notes'] ?? 'Aktivasi manual oleh Super Admin Platform.',
                ]);

                $branches = $tenant->branches()->get();
                foreach ($branches as $branch) {
                    SubscriptionBranchItem::withoutTenantScope()->create([
                        'tenant_id' => $tenant->id,
                        'subscription_id' => $subscription->id,
                        'branch_id' => $branch->id,
                        'status' => $status,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'activated_by' => $platformAdmin->id,
                    ]);
                }

                if (in_array($status, [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value], true)) {
                    $tenant->update(['status' => TenantStatus::Active->value]);
                } elseif ($status === SubscriptionStatus::Expired->value) {
                    $tenant->update(['status' => TenantStatus::Expired->value]);
                }

                $this->auditLogger->log(
                    action: 'subscription.manually_updated',
                    module: 'subscriptions',
                    entity: $subscription,
                    newValues: [
                        'plan' => $plan->code,
                        'status' => $status,
                        'ends_at' => $endsAt->toDateTimeString(),
                    ],
                    tenantId: $tenant->id,
                    actor: $platformAdmin,
                    purpose: $data['purpose'] ?? 'Pengelolaan langganan manual oleh Super Admin Platform.',
                );

                return $subscription->load('plan');
            });
        });
    }

    public function changeTenantStatus(Tenant $tenant, string $newStatus, User $platformAdmin, string $purpose): Tenant
    {
        $oldStatus = $tenant->status;
        $tenant->update(['status' => $newStatus]);

        $this->auditLogger->log(
            action: 'tenant.status_changed',
            module: 'tenants',
            entity: $tenant,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
            tenantId: $tenant->id,
            actor: $platformAdmin,
            purpose: $purpose,
        );

        return $tenant->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function savePlan(array $data, User $platformAdmin, ?SubscriptionPlan $plan = null): SubscriptionPlan
    {
        $features = $data['features'] ?? [];
        if (is_string($features)) {
            $lines = preg_split('/\r\n|\r|\n/', $features) ?: [];
            $features = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
        }

        $payload = [
            'code' => strtolower(trim((string) $data['code'])),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
            'price' => (float) $data['price'],
            'price_per_extra_branch' => (float) ($data['price_per_extra_branch'] ?? 0),
            'max_branches' => (int) $data['max_branches'],
            'max_users' => ! empty($data['max_users']) ? (int) $data['max_users'] : null,
            'trial_days' => (int) ($data['trial_days'] ?? 14),
            'features' => $features,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];

        if ($plan) {
            $old = $plan->only(['name', 'price', 'max_branches', 'is_active']);
            $plan->update($payload);
            $this->auditLogger->log('subscription_plan.updated', 'subscriptions', $plan, oldValues: $old, newValues: $payload, actor: $platformAdmin);

            return $plan->refresh();
        }

        $created = SubscriptionPlan::query()->create($payload);
        $this->auditLogger->log('subscription_plan.created', 'subscriptions', $created, newValues: $payload, actor: $platformAdmin);

        return $created;
    }
}
