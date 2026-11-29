<?php

namespace App\Services\Platform;

use App\Models\Branch;
use App\Models\IntegrationOutbox;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\TenantFile;
use App\Models\TenantWhatsAppSetting;
use App\Models\User;
use App\Models\WorkOrder;

class PlatformUsageAnalyticsService
{
    /**
     * Instrumentasi metrik penggunaan & kapasitas nyata per tenant untuk Tahap A & Tahap C (tanpa data palsu).
     *
     * @return array<string, mixed>
     */
    public function buildPlatformUsageReport(): array
    {
        $tenants = Tenant::withoutGlobalScopes()
            ->with('currentSubscription.plan')
            ->orderBy('id')
            ->get();

        $perTenant = [];
        foreach ($tenants as $t) {
            $plan = $t->currentSubscription?->plan;
            $branchesCount = Branch::withoutGlobalScopes()->where('tenant_id', $t->id)->count();
            $activeUsersCount = User::withoutGlobalScopes()->where('tenant_id', $t->id)->where('status', 'active')->count();
            $woTotal = WorkOrder::withoutGlobalScopes()->where('tenant_id', $t->id)->count();
            $wo30d = WorkOrder::withoutGlobalScopes()->where('tenant_id', $t->id)->where('created_at', '>=', now()->subDays(30))->count();
            $invoicesCount = Invoice::withoutGlobalScopes()->where('tenant_id', $t->id)->where('status', '!=', 'voided')->count();
            $paymentsCount = Payment::withoutGlobalScopes()->where('tenant_id', $t->id)->count();
            $stockMovementsCount = StockMovement::withoutGlobalScopes()->where('tenant_id', $t->id)->count();
            $filesCount = TenantFile::withoutGlobalScopes()->where('tenant_id', $t->id)->count();
            $storageBytes = (int) TenantFile::withoutGlobalScopes()->where('tenant_id', $t->id)->sum('size_bytes');
            $outboxDead = IntegrationOutbox::withoutGlobalScopes()->where('tenant_id', $t->id)->where('status', 'dead_letter')->count();
            $waSetting = TenantWhatsAppSetting::withoutGlobalScopes()->where('tenant_id', $t->id)->first();

            $perTenant[] = [
                'tenant_id' => $t->id,
                'tenant_code' => $t->code,
                'tenant_name' => $t->name,
                'status' => $t->status,
                'subscription_plan' => $plan?->name ?? 'Tanpa Paket',
                'subscription_status' => $t->currentSubscription?->status ?? 'none',
                'branches_used' => $branchesCount,
                'branches_limit' => $plan?->max_branches,
                'active_users_used' => $activeUsersCount,
                'users_limit' => $plan?->max_users,
                'work_orders_total' => $woTotal,
                'work_orders_last_30d' => $wo30d,
                'invoices_active_count' => $invoicesCount,
                'payments_count' => $paymentsCount,
                'stock_movements_count' => $stockMovementsCount,
                'files_count' => $filesCount,
                'storage_used_mb' => round($storageBytes / 1048576, 3),
                'integration_outbox_dead_letter' => $outboxDead,
                'whatsapp_mode' => $waSetting?->is_enabled ? ($waSetting->is_production_approved ? 'production' : 'sandbox') : 'manual',
            ];
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'platform_totals' => [
                'tenants_total' => count($perTenant),
                'tenants_active' => count(array_filter($perTenant, fn (array $r) => $r['status'] === 'active')),
                'branches_total' => array_sum(array_column($perTenant, 'branches_used')),
                'active_users_total' => array_sum(array_column($perTenant, 'active_users_used')),
                'work_orders_total' => array_sum(array_column($perTenant, 'work_orders_total')),
                'work_orders_last_30d' => array_sum(array_column($perTenant, 'work_orders_last_30d')),
                'invoices_active_total' => array_sum(array_column($perTenant, 'invoices_active_count')),
                'payments_total' => array_sum(array_column($perTenant, 'payments_count')),
                'stock_movements_total' => array_sum(array_column($perTenant, 'stock_movements_count')),
                'files_total' => array_sum(array_column($perTenant, 'files_count')),
                'storage_used_mb_total' => round(array_sum(array_column($perTenant, 'storage_used_mb')), 3),
            ],
            'tenants' => $perTenant,
        ];
    }
}
