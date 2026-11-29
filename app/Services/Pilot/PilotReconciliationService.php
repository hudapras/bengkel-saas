<?php

namespace App\Services\Pilot;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\AuditLog;
use App\Models\BookingPayment;
use App\Models\IntegrationOutbox;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PilotReconciliationService
{
    /**
     * Rekonsiliasi penuh saldo stok sistem terhadap buku besar mutasi kartu stok (stock_movements)
     * dan perhitungan fisik Stock Opname terakhir per cabang.
     *
     * @return array<string, mixed>
     */
    public function reconcileStock(int $tenantId, ?int $branchId = null): array
    {
        $inventories = BranchInventory::withoutGlobalScopes()
            ->with(['branch', 'sparepart'])
            ->where('tenant_id', $tenantId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('branch_id')
            ->orderBy('sparepart_id')
            ->get();

        $rows = [];
        $discrepancies = [];

        foreach ($inventories as $inv) {
            $movements = StockMovement::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('branch_inventory_id', $inv->id)
                ->orderBy('id')
                ->get();

            $byType = [
                'opening_balance' => 0.0,
                'purchase_receipt' => 0.0,
                'purchase_return' => 0.0,
                'stock_in' => 0.0,
                'stock_out' => 0.0,
                'wo_consumption' => 0.0,
                'wo_return' => 0.0,
                'stock_transfer_in' => 0.0,
                'stock_transfer_out' => 0.0,
                'stock_adjustment' => 0.0,
            ];

            $ledgerOnHand = 0.0;
            $ledgerReserved = 0.0;

            foreach ($movements as $mv) {
                $delta = (float) $mv->qty_change;
                $resDelta = (float) $mv->reserved_change;
                $ledgerOnHand += $delta;
                $ledgerReserved += $resDelta;

                $type = $mv->movement_type;
                if (array_key_exists($type, $byType)) {
                    $byType[$type] = round($byType[$type] + $delta, 2);
                }
            }

            $ledgerOnHand = round($ledgerOnHand, 2);
            $ledgerReserved = round($ledgerReserved, 2);
            $systemOnHand = round((float) $inv->qty_on_hand, 2);
            $systemReserved = round((float) $inv->qty_reserved, 2);
            $varianceLedger = round($systemOnHand - $ledgerOnHand, 2);
            $varianceReserved = round($systemReserved - $ledgerReserved, 2);

            $latestOpnameItem = StockOpnameItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('sparepart_id', $inv->sparepart_id)
                ->whereHas('stockOpname', fn ($oq) => $oq->where('branch_id', $inv->branch_id)->where('status', 'approved'))
                ->latest('id')
                ->first();

            $isBalanced = abs($varianceLedger) < 0.001 && abs($varianceReserved) < 0.001;

            $row = [
                'branch_code' => $inv->branch?->branch_code ?? '-',
                'branch_name' => $inv->branch?->name ?? '-',
                'sku' => $inv->sparepart?->sku ?? '-',
                'sparepart_name' => $inv->sparepart?->name ?? '-',
                'opening_balance' => $byType['opening_balance'],
                'purchase_and_stock_in' => round($byType['purchase_receipt'] + $byType['stock_in'], 2),
                'transfer_in' => $byType['stock_transfer_in'],
                'transfer_out' => abs($byType['stock_transfer_out']),
                'wo_consumption' => abs($byType['wo_consumption']),
                'manual_stock_out' => abs($byType['stock_out']),
                'wo_return' => $byType['wo_return'],
                'opname_adjustment' => $byType['stock_adjustment'],
                'expected_on_hand_from_ledger' => $ledgerOnHand,
                'system_qty_on_hand' => $systemOnHand,
                'expected_reserved_from_ledger' => $ledgerReserved,
                'system_qty_reserved' => $systemReserved,
                'last_approved_physical_qty' => $latestOpnameItem ? (float) $latestOpnameItem->physical_qty : null,
                'ledger_variance' => $varianceLedger,
                'reserved_variance' => $varianceReserved,
                'status' => $isBalanced ? 'MATCH' : 'DISCREPANCY',
            ];

            $rows[] = $row;
            if (! $isBalanced) {
                $discrepancies[] = $row;
            }
        }

        return [
            'checked_at' => now()->toIso8601String(),
            'total_sku_branch_checked' => count($rows),
            'discrepancy_count' => count($discrepancies),
            'status' => count($discrepancies) === 0 ? 'PASS' : 'FAIL',
            'rows' => $rows,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * Rekonsiliasi persamaan akuntansi seluruh Invoice non-void terhadap item, alokasi DP,
     * pembayaran tunai/transfer/QRIS/EDC, refund, dan sisa piutang tanpa memodifikasi data historis.
     *
     * @return array<string, mixed>
     */
    public function reconcileInvoices(int $tenantId, ?int $branchId = null): array
    {
        $invoices = Invoice::withoutGlobalScopes()
            ->with(['branch', 'workOrder'])
            ->where('tenant_id', $tenantId)
            ->where('status', '!=', 'voided')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('id')
            ->get();

        $rows = [];
        $unbalanced = [];

        $totals = [
            'services_total' => 0.0,
            'spareparts_total' => 0.0,
            'additional_fees_total' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'grand_total' => 0.0,
            'dp_allocated_total' => 0.0,
            'cash_paid_total' => 0.0,
            'non_cash_paid_total' => 0.0,
            'refund_total' => 0.0,
            'receivables_total' => 0.0,
        ];

        foreach ($invoices as $inv) {
            $computedGrand = round(
                (float) $inv->subtotal_services
                + (float) $inv->subtotal_parts
                + (float) $inv->additional_fees
                - (float) $inv->discount_amount
                + (float) $inv->tax_amount,
                2
            );

            $allocDp = round((float) PaymentAllocation::withoutGlobalScopes()
                ->where('invoice_id', $inv->id)
                ->where('status', 'active')
                ->sum('amount'), 2);

            $payments = Payment::withoutGlobalScopes()
                ->where('invoice_id', $inv->id)
                ->whereIn('status', ['success', 'partially_refunded', 'refunded'])
                ->get();

            $cashNet = 0.0;
            $nonCashNet = 0.0;
            $refundSum = round((float) PaymentRefund::withoutGlobalScopes()
                ->where('invoice_id', $inv->id)
                ->where('status', 'completed')
                ->sum('amount'), 2);

            $grossReceived = 0.0;
            $totalPaymentRefunded = 0.0;
            $rawCashNet = 0.0;
            $rawNonCashNet = 0.0;
            foreach ($payments as $p) {
                $grossReceived = round($grossReceived + (float) $p->amount, 2);
                $totalPaymentRefunded = round($totalPaymentRefunded + (float) $p->refunded_amount, 2);
                $rowNet = max(0.0, round((float) $p->amount - (float) $p->refunded_amount, 2));
                if ($p->payment_method === 'cash') {
                    $rawCashNet = round($rawCashNet + $rowNet, 2);
                } else {
                    $rawNonCashNet = round($rawNonCashNet + $rowNet, 2);
                }
            }
            $netCashReceived = max(0.0, round($grossReceived - $totalPaymentRefunded, 2));
            $neededAfterDp = max(0.0, round((float) $inv->grand_total - $allocDp, 2));
            $netAppliedSum = min($netCashReceived, $neededAfterDp);
            $cashApplied = min($rawCashNet, $netAppliedSum);
            $nonCashApplied = max(0.0, round($netAppliedSum - $cashApplied, 2));
            $cashNet += $cashApplied;
            $nonCashNet += $nonCashApplied;

            $expectedBalanceDue = max(0.0, round((float) $inv->grand_total - $allocDp - $netAppliedSum, 2));

            $headerMatch = abs($computedGrand - (float) $inv->grand_total) < 0.01;
            $dpMatch = abs($allocDp - (float) $inv->dp_allocated_amount) < 0.01;
            $paidMatch = abs($netAppliedSum - (float) $inv->paid_amount) < 0.01;
            $dueMatch = abs($expectedBalanceDue - (float) $inv->balance_due) < 0.01;
            $isConsistent = $headerMatch && $dpMatch && $paidMatch && $dueMatch;

            $row = [
                'invoice_number' => $inv->invoice_number,
                'branch_code' => $inv->branch?->branch_code ?? '-',
                'wo_number' => $inv->workOrder?->wo_number ?? '-',
                'status' => $inv->status,
                'subtotal_services' => (float) $inv->subtotal_services,
                'subtotal_parts' => (float) $inv->subtotal_parts,
                'discount_amount' => (float) $inv->discount_amount,
                'tax_amount' => (float) $inv->tax_amount,
                'grand_total' => (float) $inv->grand_total,
                'dp_allocated_amount' => (float) $inv->dp_allocated_amount,
                'paid_amount' => (float) $inv->paid_amount,
                'refund_total' => $refundSum,
                'balance_due' => (float) $inv->balance_due,
                'expected_balance_due' => $expectedBalanceDue,
                'status_check' => $isConsistent ? 'MATCH' : 'UNBALANCED',
            ];

            $rows[] = $row;
            if (! $isConsistent) {
                $unbalanced[] = $row;
            }

            $totals['services_total'] = round($totals['services_total'] + (float) $inv->subtotal_services, 2);
            $totals['spareparts_total'] = round($totals['spareparts_total'] + (float) $inv->subtotal_parts, 2);
            $totals['additional_fees_total'] = round($totals['additional_fees_total'] + (float) $inv->additional_fees, 2);
            $totals['discount_total'] = round($totals['discount_total'] + (float) $inv->discount_amount, 2);
            $totals['tax_total'] = round($totals['tax_total'] + (float) $inv->tax_amount, 2);
            $totals['grand_total'] = round($totals['grand_total'] + (float) $inv->grand_total, 2);
            $totals['dp_allocated_total'] = round($totals['dp_allocated_total'] + $allocDp, 2);
            $totals['cash_paid_total'] = round($totals['cash_paid_total'] + $cashNet, 2);
            $totals['non_cash_paid_total'] = round($totals['non_cash_paid_total'] + $nonCashNet, 2);
            $totals['refund_total'] = round($totals['refund_total'] + $refundSum, 2);
            $totals['receivables_total'] = round($totals['receivables_total'] + (float) $inv->balance_due, 2);
        }

        return [
            'checked_at' => now()->toIso8601String(),
            'invoices_checked' => count($rows),
            'unbalanced_count' => count($unbalanced),
            'status' => count($unbalanced) === 0 ? 'PASS' : 'FAIL',
            'totals' => $totals,
            'rows' => $rows,
            'unbalanced' => $unbalanced,
        ];
    }

    /**
     * Evaluasi kesiapan teknis Pilot untuk satu tenant bengkel (minimal 2 cabang, RBAC, storage, rekonsiliasi).
     *
     * @return array<string, mixed>
     */
    public function evaluateTechnicalPilotReadiness(Tenant $tenant): array
    {
        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $diskName = (string) config('bms.private_disk', 'local');
        $probePath = "tenants/{$tenant->uuid}/_pilot_probe.txt";
        Storage::disk($diskName)->put($probePath, 'ok');
        $storageOk = Storage::disk($diskName)->exists($probePath);
        Storage::disk($diskName)->delete($probePath);

        $activeBranchesCount = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->count();

        $rolesCount = Role::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->count();

        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        $stockRec = $this->reconcileStock($tenant->id);
        $invoiceRec = $this->reconcileInvoices($tenant->id);

        $checks = [
            'database_connection' => $dbOk ? 'PASS' : 'FAIL',
            'private_tenant_storage' => $storageOk ? 'PASS' : 'FAIL',
            'minimum_two_active_branches' => $activeBranchesCount >= 2 ? 'PASS' : 'FAIL',
            'tenant_rbac_roles_provisioned' => $rolesCount >= 8 ? 'PASS' : 'FAIL',
            'queue_failed_jobs_clean' => $failedJobs === 0 ? 'PASS' : 'FAIL',
            'stock_reconciliation_gate' => $stockRec['status'],
            'invoice_reconciliation_gate' => $invoiceRec['status'],
        ];

        $hasFail = in_array('FAIL', $checks, true);

        return [
            'tenant_slug' => $tenant->slug,
            'active_branches_count' => $activeBranchesCount,
            'roles_count' => $rolesCount,
            'checks' => $checks,
            'technical_verdict' => $hasFail ? 'NEEDS FIX' : 'READY FOR PILOT',
            'stock_summary' => [
                'checked' => $stockRec['total_sku_branch_checked'],
                'discrepancies' => $stockRec['discrepancy_count'],
            ],
            'invoice_summary' => [
                'checked' => $invoiceRec['invoices_checked'],
                'unbalanced' => $invoiceRec['unbalanced_count'],
            ],
        ];
    }

    /**
     * Menyusun 11 indikator Monitoring Operasional Pilot (Section 9) tanpa membocorkan password, token, atau secret.
     *
     * @return array<string, mixed>
     */
    public function buildPilotMonitoringDashboard(int $tenantId): array
    {
        $stockRec = $this->reconcileStock($tenantId);
        $invoiceRec = $this->reconcileInvoices($tenantId);

        $failedJobsCount = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->count()
            : 0;

        $pendingOutboxCount = Schema::hasTable('integration_outboxes')
            ? IntegrationOutbox::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['pending', 'retrying'])
                ->count()
            : 0;

        $syncedOutboxCount = Schema::hasTable('integration_outboxes')
            ? IntegrationOutbox::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'synced')
                ->count()
            : 0;

        $failedOutboxCount = Schema::hasTable('integration_outboxes')
            ? IntegrationOutbox::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'failed')
                ->count()
            : 0;

        $failedWebhooksCount = Schema::hasTable('payment_webhook_logs')
            ? PaymentWebhookLog::query()
                ->where('tenant_id', $tenantId)
                ->where(fn ($q) => $q->where('signature_valid', false)->orWhere('processing_status', 'failed'))
                ->count()
            : 0;

        $loginActivity = AuditLog::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('action', ['auth.login', 'auth.login_failed', 'auth.login_blocked_inactive', 'auth.logout'])
            ->latest('id')
            ->limit(15)
            ->get(['id', 'action', 'user_id', 'ip_address', 'new_values', 'created_at'])
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'user_id' => $log->user_id,
                'ip_address' => $log->ip_address,
                'email_hint' => $this->maskSensitiveArray($log->new_values ?? [])['email'] ?? null,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();

        $uploadFailuresCount = AuditLog::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('action', 'file.upload_failed')
            ->count();

        $appAndApiErrors = AuditLog::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('action', ['system.app_error', 'system.api_error'])
            ->latest('id')
            ->limit(10)
            ->get(['id', 'action', 'module', 'new_values', 'created_at'])
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'module' => $log->module,
                'details' => $this->maskSensitiveArray($log->new_values ?? []),
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();

        $pendingOpnameVariances = StockOpname::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'pending_approval')
            ->count();

        $problematicDpPayments = BookingPayment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(fn ($q) => $q->whereIn('status', ['failed', 'expired'])->orWhere('overpayment_amount', '>', 0))
            ->count();

        $failedInvoicePayments = Payment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'failed')
            ->count();

        return [
            'checked_at' => now()->toIso8601String(),
            'indicators' => [
                'app_and_api_errors_recent_count' => count($appAndApiErrors),
                'failed_queue_jobs_count' => $failedJobsCount,
                'pending_integrations_count' => $pendingOutboxCount,
                'failed_webhooks_count' => $failedWebhooksCount,
                'service_history_synced_count' => $syncedOutboxCount,
                'service_history_failed_count' => $failedOutboxCount,
                'photo_upload_failures_count' => $uploadFailuresCount,
                'stock_ledger_discrepancies_count' => $stockRec['discrepancy_count'],
                'pending_opname_approvals_count' => $pendingOpnameVariances,
                'unbalanced_invoices_count' => $invoiceRec['unbalanced_count'],
                'problematic_payments_count' => $problematicDpPayments + $failedInvoicePayments,
            ],
            'login_activity' => $loginActivity,
            'recent_errors' => $appAndApiErrors,
            'stock_discrepancies' => $stockRec['discrepancies'],
            'unbalanced_invoices' => $invoiceRec['unbalanced'],
        ];
    }

    /**
     * Masking rekursif agar password, token, OTP, atau secret key tidak pernah bocor ke layar monitoring.
     *
     * @param  array<int|string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function maskSensitiveArray(array $payload): array
    {
        $sensitiveKeys = ['password', 'password_confirmation', 'token', 'plain_token', 'otp', 'otp_code', 'plain_otp', 'secret', 'webhook_secret', 'authorization', 'client_secret'];
        $clean = [];

        foreach ($payload as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $sensitiveKeys, true)) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = $this->maskSensitiveArray($v);
            } else {
                $clean[$k] = $v;
            }
        }

        return $clean;
    }
}
