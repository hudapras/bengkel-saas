<?php

namespace App\Services\Reporting;

use App\Enums\WorkOrderStatus;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingPaymentRefund;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MechanicAssignment;
use App\Models\MechanicWorkLog;
use App\Models\Payment;
use App\Models\QualityControl;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VehicleCheckin;
use App\Models\WorkOrder;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantStorageService $storageService,
        private readonly ReportExportService $exportService,
    ) {}

    /**
     * Menghasilkan seluruh 7 Laporan Operasional P0 secara terisolasi per tenant & cabang.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildOperationalDashboard(User $actor, array $filters = []): array
    {
        $tenantId = (int) $actor->tenant_id;
        $branchIds = $this->resolveAllowedBranchIds($actor, isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null);

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->startOfDay()
            : now()->startOfMonth()->startOfDay();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->endOfDay()
            : now()->endOfDay();

        if ($dateTo->lt($dateFrom)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        // 1. Ringkasan Harian / Periode Operasional
        $bookingsQuery = $this->scopeBranches(Booking::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->whereBetween('booking_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);

        $checkinsCount = $this->scopeBranches(VehicleCheckin::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->whereBetween('checked_in_at', [$dateFrom, $dateTo])
            ->count();

        $woCreatedCount = $this->scopeBranches(WorkOrder::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->whereBetween('entered_at', [$dateFrom, $dateTo])
            ->count();

        $woCompletedCount = $this->scopeBranches(WorkOrder::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->where('status', WorkOrderStatus::Completed->value)
            ->whereBetween('completed_at', [$dateFrom, $dateTo])
            ->count();

        $qcPassedCount = $this->scopeBranches(QualityControl::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->where('result', 'passed')
            ->whereBetween('inspected_at', [$dateFrom, $dateTo])
            ->count();

        $qcReworkCount = $this->scopeBranches(QualityControl::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->where('result', 'failed_rework')
            ->whereBetween('inspected_at', [$dateFrom, $dateTo])
            ->count();

        $dailySummary = [
            'bookings_total' => (clone $bookingsQuery)->count(),
            'bookings_confirmed' => (clone $bookingsQuery)->whereIn('status', ['confirmed', 'checked_in'])->count(),
            'bookings_cancelled' => (clone $bookingsQuery)->where('status', 'cancelled')->count(),
            'checkins_total' => $checkinsCount,
            'work_orders_created' => $woCreatedCount,
            'work_orders_completed' => $woCompletedCount,
            'qc_passed' => $qcPassedCount,
            'qc_rework' => $qcReworkCount,
        ];

        // 2. Pendapatan Jasa vs Suku Cadang (HANYA dari Invoice sah non-void; DP tanpa Invoice TIDAK dihitung penjualan!)
        $validInvoicesQuery = $this->scopeBranches(
            Invoice::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'voided'),
            $branchIds
        )->whereBetween('issued_at', [$dateFrom, $dateTo]);

        $validInvoiceIds = (clone $validInvoicesQuery)->pluck('id')->all();

        $serviceRevenue = round((float) (clone $validInvoicesQuery)->sum('subtotal_services'), 2);
        $partsRevenue = round((float) (clone $validInvoicesQuery)->sum('subtotal_parts'), 2);
        $additionalFeesRevenue = round((float) (clone $validInvoicesQuery)->sum('additional_fees'), 2);
        $discountTotal = round((float) (clone $validInvoicesQuery)->sum('discount_amount'), 2);
        $taxTotal = round((float) (clone $validInvoicesQuery)->sum('tax_amount'), 2);
        $grossInvoicedSales = round((float) (clone $validInvoicesQuery)->sum('grand_total'), 2);

        $sparepartCogsSnapshot = 0.0;
        $sparepartNetSalesSnapshot = 0.0;
        if ($validInvoiceIds !== []) {
            $partItems = InvoiceItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('invoice_id', $validInvoiceIds)
                ->where('item_type', 'sparepart')
                ->get(['work_order_item_id', 'qty', 'unit_price', 'unit_cost_snapshot', 'discount_amount']);

            // Perhitungkan retur suku cadang (wo_return) yang terjadi pada item WO terkait
            $woItemIds = $partItems->pluck('work_order_item_id')->filter()->all();
            $returnedByWoItemId = $woItemIds === []
                ? []
                : \App\Models\StockReservation::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('work_order_item_id', $woItemIds)
                    ->pluck('qty_returned', 'work_order_item_id')
                    ->map(fn ($v) => (float) $v)
                    ->all();

            foreach ($partItems as $pItem) {
                $grossQty = (float) $pItem->qty;
                $retQty = $pItem->work_order_item_id ? ($returnedByWoItemId[$pItem->work_order_item_id] ?? 0.0) : 0.0;
                $netSoldQty = max(0.0, round($grossQty - $retQty, 2));
                $ratio = $grossQty > 0 ? ($netSoldQty / $grossQty) : 0.0;

                $lineNetBeforeTax = max(0, ($netSoldQty * (float) $pItem->unit_price) - ((float) $pItem->discount_amount * $ratio));
                // ATURAN 5.1: Selalu gunakan unit_cost_snapshot historis, JANGAN harga beli terbaru!
                $lineCogs = $netSoldQty * (float) $pItem->unit_cost_snapshot;
                $sparepartNetSalesSnapshot += $lineNetBeforeTax;
                $sparepartCogsSnapshot += $lineCogs;
            }
        }

        $sparepartCogsSnapshot = round($sparepartCogsSnapshot, 2);
        $sparepartGrossProfit = round($sparepartNetSalesSnapshot - $sparepartCogsSnapshot, 2);

        $revenueSummary = [
            'invoices_count' => count($validInvoiceIds),
            'service_revenue' => $serviceRevenue,
            'sparepart_revenue' => $partsRevenue,
            'additional_fees_revenue' => $additionalFeesRevenue,
            'discount_total' => $discountTotal,
            'tax_total' => $taxTotal,
            'total_invoiced_sales' => $grossInvoicedSales,
            'sparepart_cogs_snapshot' => $sparepartCogsSnapshot,
            'sparepart_gross_profit' => $sparepartGrossProfit,
            'gross_profit_disclaimer' => 'Laba Kotor Suku Cadang (dihitung dari harga jual bersih dikurangi snapshot HPP barang keluar; belum dikurangi biaya operasional, gaji, atau beban bengkel lainnya — bukan Laba Bersih).',
        ];

        // 3. Rekap Status Work Order Aktif & Historis Cabang
        $rawStatusCounts = $this->scopeBranches(WorkOrder::withoutGlobalScopes()->where('tenant_id', $tenantId), $branchIds)
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        $woStatusBreakdown = [];
        foreach (WorkOrderStatus::cases() as $stCase) {
            $woStatusBreakdown[] = [
                'status' => $stCase->value,
                'label' => $stCase->label(),
                'count' => (int) ($rawStatusCounts[$stCase->value] ?? 0),
            ];
        }

        // 4. Kinerja & Produktivitas Mekanik
        $mechanics = User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereHas('roles', fn ($rq) => $rq->where('slug', 'mechanic'))
            ->when($branchIds !== null, fn ($uq) => $uq->whereHas('branches', fn ($bq) => $bq->whereIn('branches.id', $branchIds)))
            ->orderBy('name')
            ->get();

        $mechanicPerformance = [];
        foreach ($mechanics as $mech) {
            $assignQuery = $this->scopeBranches(
                MechanicAssignment::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('mechanic_id', $mech->id)
                    ->where('status', '!=', 'cancelled'),
                $branchIds
            )->whereBetween('created_at', [$dateFrom, $dateTo]);

            $logsQuery = $this->scopeBranches(
                MechanicWorkLog::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('mechanic_id', $mech->id),
                $branchIds
            )->whereBetween('logged_at', [$dateFrom, $dateTo]);

            $assignedTotal = (clone $assignQuery)->count();
            $completedTotal = (clone $assignQuery)->where('status', 'completed')->count();
            $durationFromAssignments = (int) (clone $assignQuery)->sum('actual_minutes');
            $durationFromLogs = (int) (clone $logsQuery)->sum('duration_minutes');

            $mechanicPerformance[] = [
                'mechanic_id' => $mech->id,
                'mechanic_name' => $mech->name,
                'assigned_tasks' => $assignedTotal,
                'completed_tasks' => $completedTotal,
                'total_duration_minutes' => max($durationFromAssignments, $durationFromLogs),
                'additional_findings_count' => (clone $logsQuery)->where('log_type', 'additional_finding')->count(),
            ];
        }

        // 5. Kesehatan Stok, Nilai Persediaan & Peringatan Stok Minimum
        $invItems = $this->scopeBranches(
            BranchInventory::withoutGlobalScopes()
                ->with(['sparepart', 'branch'])
                ->where('tenant_id', $tenantId),
            $branchIds
        )->get();

        $inventoryValuation = 0.0;
        $lowStockItems = [];
        foreach ($invItems as $bInv) {
            $inventoryValuation += (float) $bInv->qty_on_hand * (float) $bInv->average_cost;
            if ((float) $bInv->qty_on_hand <= (float) $bInv->min_stock) {
                $lowStockItems[] = [
                    'branch_name' => $bInv->branch?->name ?? '-',
                    'sku' => $bInv->sparepart?->sku ?? '-',
                    'sparepart_name' => $bInv->sparepart?->name ?? '-',
                    'qty_on_hand' => (float) $bInv->qty_on_hand,
                    'qty_reserved' => (float) $bInv->qty_reserved,
                    'min_stock' => (float) $bInv->min_stock,
                    'unit' => $bInv->sparepart?->unit ?? 'pcs',
                ];
            }
        }

        $movementCounts = $this->scopeBranches(
            StockMovement::withoutGlobalScopes()->where('tenant_id', $tenantId),
            $branchIds
        )
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->selectRaw('movement_type, SUM(ABS(qty_change)) as total_qty')
            ->groupBy('movement_type')
            ->pluck('total_qty', 'movement_type')
            ->map(fn ($v) => round((float) $v, 2))
            ->all();

        $inventorySummary = [
            'sku_branch_rows' => $invItems->count(),
            'inventory_valuation_cost' => round($inventoryValuation, 2),
            'low_stock_count' => count($lowStockItems),
            'low_stock_items' => $lowStockItems,
            'movements_by_type' => $movementCounts,
        ];

        // 6. Rekonsiliasi Uang Muka (DP) Diterima vs Dialokasikan vs Belum Dialokasikan
        $paidDpQuery = $this->scopeBranches(
            BookingPayment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['success', 'partially_refunded', 'refunded']),
            $branchIds
        )->whereBetween('paid_at', [$dateFrom, $dateTo]);

        $dpReceivedPeriod = round((float) (clone $paidDpQuery)->sum('amount'), 2);
        $dpAllocatedPeriod = round((float) (clone $paidDpQuery)->sum('allocated_amount'), 2);

        $allActiveDpRows = $this->scopeBranches(
            BookingPayment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['success', 'partially_refunded']),
            $branchIds
        )->get(['id', 'amount', 'allocated_amount', 'overpayment_amount']);

        $refundedByDpId = $allActiveDpRows->isEmpty()
            ? []
            : BookingPaymentRefund::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('booking_payment_id', $allActiveDpRows->pluck('id')->all())
                ->where('status', 'completed')
                ->selectRaw('booking_payment_id, SUM(amount) as total_refunded')
                ->groupBy('booking_payment_id')
                ->pluck('total_refunded', 'booking_payment_id')
                ->map(fn ($v) => (float) $v)
                ->all();

        $dpUnallocatedLiability = 0.0;
        foreach ($allActiveDpRows as $dpRow) {
            $refundedOnRow = $refundedByDpId[$dpRow->id] ?? 0.0;
            $dpUnallocatedLiability += max(0, (float) $dpRow->amount - (float) $dpRow->allocated_amount - $refundedOnRow - (float) $dpRow->overpayment_amount);
        }
        $dpUnallocatedLiability = round($dpUnallocatedLiability, 2);

        $dpRefundedPeriod = round((float) $this->scopeBranches(
            BookingPaymentRefund::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'completed'),
            $branchIds
        )->whereBetween('refunded_at', [$dateFrom, $dateTo])->sum('amount'), 2);

        $dpReconciliation = [
            'dp_received_in_period' => $dpReceivedPeriod,
            'dp_allocated_in_period' => $dpAllocatedPeriod,
            'dp_refunded_in_period' => $dpRefundedPeriod,
            'dp_unallocated_liability_balance' => $dpUnallocatedLiability,
        ];

        // 7. Penerimaan Kasir per Metode Pembayaran & Piutang Berjalan
        $paymentsInPeriod = $this->scopeBranches(
            Payment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['success', 'partially_refunded', 'refunded']),
            $branchIds
        )->whereBetween('paid_at', [$dateFrom, $dateTo])->get(['payment_method', 'amount', 'applied_amount', 'refunded_amount']);

        $byMethod = [
            'cash' => 0.0,
            'manual_transfer' => 0.0,
            'qris' => 0.0,
            'edc_card' => 0.0,
        ];
        foreach ($paymentsInPeriod as $pay) {
            $net = max(0, min((float) $pay->applied_amount, round((float) $pay->amount - (float) $pay->refunded_amount, 2)));
            $method = $pay->payment_method;
            $byMethod[$method] = round(($byMethod[$method] ?? 0.0) + $net, 2);
        }

        $receivablesTotal = round((float) $this->scopeBranches(
            Invoice::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'voided')
                ->where('balance_due', '>', 0),
            $branchIds
        )->sum('balance_due'), 2);

        $paymentAndReceivables = [
            'net_collected_by_method' => $byMethod,
            'net_collected_total' => round(array_sum($byMethod), 2),
            'active_receivables_total' => $receivablesTotal,
        ];

        return [
            'period' => [
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'branch_id' => $filters['branch_id'] ?? null,
            ],
            'daily_summary' => $dailySummary,
            'revenue_summary' => $revenueSummary,
            'work_order_status_breakdown' => $woStatusBreakdown,
            'mechanic_performance' => $mechanicPerformance,
            'inventory_summary' => $inventorySummary,
            'dp_reconciliation' => $dpReconciliation,
            'payment_and_receivables' => $paymentAndReceivables,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportOperationalCsv(User $actor, array $filters = []): StreamedResponse
    {
        $report = $this->buildOperationalDashboard($actor, $filters);
        $rev = $report['revenue_summary'];
        $dp = $report['dp_reconciliation'];
        $pay = $report['payment_and_receivables'];
        $daily = $report['daily_summary'];

        $headers = ['Kategori Laporan', 'Indikator', 'Nilai', 'Satuan / Keterangan'];
        $rows = [
            ['Periode', 'Tanggal Mulai s/d Akhir', $report['period']['date_from'].' s/d '.$report['period']['date_to'], 'Filter Cabang: '.($report['period']['branch_id'] ?: 'Semua Cabang Diizinkan')],
            ['Operasional', 'Total Booking', $daily['bookings_total'], 'unit'],
            ['Operasional', 'Check-in Kendaraan', $daily['checkins_total'], 'unit'],
            ['Operasional', 'Work Order Dibuka', $daily['work_orders_created'], 'dokumen'],
            ['Operasional', 'Work Order Selesai', $daily['work_orders_completed'], 'dokumen'],
            ['Quality Control', 'Lulus QC vs Rework', $daily['qc_passed'].' / '.$daily['qc_rework'], 'pemeriksaan'],
            ['Pendapatan Invoice Sah', 'Pendapatan Jasa', $rev['service_revenue'], 'IDR'],
            ['Pendapatan Invoice Sah', 'Pendapatan Suku Cadang', $rev['sparepart_revenue'], 'IDR'],
            ['Pendapatan Invoice Sah', 'Total Penjualan (Invoice Non-Void)', $rev['total_invoiced_sales'], 'IDR (DP tanpa invoice tidak dihitung penjualan)'],
            ['Margin Suku Cadang', 'HPP Suku Cadang (Snapshot)', $rev['sparepart_cogs_snapshot'], 'IDR'],
            ['Margin Suku Cadang', 'Laba Kotor Suku Cadang', $rev['sparepart_gross_profit'], 'IDR (Bukan Laba Bersih)'],
            ['Rekonsiliasi DP', 'DP Diterima Periode Ini', $dp['dp_received_in_period'], 'IDR'],
            ['Rekonsiliasi DP', 'DP Dialokasikan ke Invoice', $dp['dp_allocated_in_period'], 'IDR'],
            ['Rekonsiliasi DP', 'Saldo Kewajiban DP Belum Dialokasikan', $dp['dp_unallocated_liability_balance'], 'IDR'],
            ['Kasir & Piutang', 'Total Penerimaan Kasir Bersih', $pay['net_collected_total'], 'IDR'],
            ['Kasir & Piutang', 'Saldo Piutang Invoice Berjalan', $pay['active_receivables_total'], 'IDR'],
        ];

        return $this->storageService->streamCsvExport('reports', 'laporan-operasional', $headers, $rows);
    }

    /**
     * 5.1 Laporan Lanjutan Laba Kotor Suku Cadang (bukan Laba Bersih!) dengan metode Moving Weighted Average historis
     * serta memperhitungkan retur dan memisahkan transaksi yang belum difinalisasi ke Invoice.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildSparepartGrossProfitReport(User $actor, array $filters = []): array
    {
        $tenantId = (int) $actor->tenant_id;
        $branchIds = $this->resolveAllowedBranchIds($actor, isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null);
        $sparepartFilterId = ! empty($filters['sparepart_id']) ? (int) $filters['sparepart_id'] : null;

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->startOfDay()
            : now()->startOfMonth()->startOfDay();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->endOfDay()
            : now()->endOfDay();

        $invoicesQuery = $this->scopeBranches(
            Invoice::withoutGlobalScopes()
                ->with(['branch', 'workOrder'])
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'voided'),
            $branchIds
        )->whereBetween('issued_at', [$dateFrom, $dateTo]);

        $invoicesById = $invoicesQuery->get()->keyBy('id');
        $invoiceIds = $invoicesById->keys()->all();

        $detailRows = [];
        $totalNetSales = 0.0;
        $totalHistoricalCogs = 0.0;

        if ($invoiceIds !== []) {
            $itemsQuery = InvoiceItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('invoice_id', $invoiceIds)
                ->where('item_type', 'sparepart')
                ->when($sparepartFilterId !== null, fn ($q) => $q->where('source_item_id', $sparepartFilterId))
                ->orderBy('invoice_id');

            $items = $itemsQuery->get();
            $woItemIds = $items->pluck('work_order_item_id')->filter()->all();
            $returnedMap = $woItemIds === []
                ? []
                : \App\Models\StockReservation::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('work_order_item_id', $woItemIds)
                    ->pluck('qty_returned', 'work_order_item_id')
                    ->map(fn ($v) => (float) $v)
                    ->all();

            foreach ($items as $it) {
                $inv = $invoicesById[$it->invoice_id] ?? null;
                $grossQty = (float) $it->qty;
                $returnedQty = $it->work_order_item_id ? ($returnedMap[$it->work_order_item_id] ?? 0.0) : 0.0;
                $netQty = max(0.0, round($grossQty - $returnedQty, 2));
                $ratio = $grossQty > 0 ? ($netQty / $grossQty) : 0.0;

                $netSales = round(max(0.0, ($netQty * (float) $it->unit_price) - ((float) $it->discount_amount * $ratio)), 2);
                $cogs = round($netQty * (float) $it->unit_cost_snapshot, 2);
                $grossProfit = round($netSales - $cogs, 2);

                $totalNetSales = round($totalNetSales + $netSales, 2);
                $totalHistoricalCogs = round($totalHistoricalCogs + $cogs, 2);

                $detailRows[] = [
                    'invoice_number' => $inv?->invoice_number ?? '-',
                    'wo_number' => $inv?->workOrder?->wo_number ?? '-',
                    'branch_name' => $inv?->branch?->name ?? '-',
                    'issued_at' => $inv?->issued_at?->toDateString() ?? '-',
                    'sku' => $it->item_code_snapshot ?? '-',
                    'item_name' => $it->item_name,
                    'qty_invoiced' => $grossQty,
                    'qty_returned' => $returnedQty,
                    'qty_net_sold' => $netQty,
                    'unit_price' => (float) $it->unit_price,
                    'historical_unit_cost' => (float) $it->unit_cost_snapshot,
                    'net_sales' => $netSales,
                    'historical_cogs' => $cogs,
                    'gross_profit' => $grossProfit,
                ];
            }
        }

        // Hitung terpisah pemakaian suku cadang pada WO yang BELUM difinalisasi menjadi Invoice (tidak dicampur ke realisasi Laba Kotor)
        $unfinalizedWoIds = $this->scopeBranches(
            WorkOrder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNotIn('status', [WorkOrderStatus::Cancelled->value]),
            $branchIds
        )
            ->whereDoesntHave('invoices', fn ($iq) => $iq->withoutGlobalScopes()->where('status', '!=', 'voided'))
            ->pluck('id')
            ->all();

        $unfinalizedWipCost = 0.0;
        if ($unfinalizedWoIds !== []) {
            $wipRes = \App\Models\StockReservation::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('work_order_id', $unfinalizedWoIds)
                ->when($sparepartFilterId !== null, fn ($q) => $q->where('sparepart_id', $sparepartFilterId))
                ->get(['work_order_item_id', 'qty_consumed', 'qty_returned']);

            foreach ($wipRes as $r) {
                $netUsed = max(0.0, (float) $r->qty_consumed - (float) $r->qty_returned);
                if ($netUsed > 0 && $r->work_order_item_id) {
                    $costSnap = (float) \App\Models\WorkOrderItem::withoutGlobalScopes()->whereKey($r->work_order_item_id)->value('unit_cost_snapshot');
                    $unfinalizedWipCost += $netUsed * $costSnap;
                }
            }
        }

        return [
            'report_title' => 'Laporan Laba Kotor Suku Cadang (Bukan Laba Bersih)',
            'costing_method' => 'Moving Weighted Average (Rata-Rata Tertimbang Bergerak — Snapshot HPP Historis saat Transaksi)',
            'disclaimer' => 'Laporan ini menghitung Laba Kotor Suku Cadang (Penjualan Suku Cadang Bersih dikurangi HPP Historis Suku Cadang Terjual), BUKAN Laba Bersih karena aplikasi tidak mencatat seluruh beban operasional dan gaji.',
            'period' => ['date_from' => $dateFrom->toDateString(), 'date_to' => $dateTo->toDateString()],
            'summary' => [
                'net_sparepart_sales' => $totalNetSales,
                'historical_cogs' => $totalHistoricalCogs,
                'sparepart_gross_profit' => round($totalNetSales - $totalHistoricalCogs, 2),
                'unfinalized_wip_parts_cost' => round($unfinalizedWipCost, 2),
                'transactions_count' => count($detailRows),
            ],
            'details' => $detailRows,
        ];
    }

    /**
     * 5.2 Laporan Lanjutan Nilai Stok (menampilkan seluruh item cabang termasuk item tanpa saldo / saldo 0).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildStockValuationReport(User $actor, array $filters = []): array
    {
        $tenantId = (int) $actor->tenant_id;
        $branchIds = $this->resolveAllowedBranchIds($actor, isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null);
        $sparepartFilterId = ! empty($filters['sparepart_id']) ? (int) $filters['sparepart_id'] : null;

        $branches = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))
            ->orderBy('id')
            ->get();

        $spareparts = \App\Models\Sparepart::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->when($sparepartFilterId !== null, fn ($q) => $q->where('id', $sparepartFilterId))
            ->orderBy('sku')
            ->get();

        $invMap = BranchInventory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when($sparepartFilterId !== null, fn ($q) => $q->where('sparepart_id', $sparepartFilterId))
            ->get()
            ->keyBy(fn (BranchInventory $bi) => $bi->branch_id.':'.$bi->sparepart_id);

        $rows = [];
        $totalValue = 0.0;
        $belowMinCount = 0;
        $zeroBalanceCount = 0;

        foreach ($branches as $br) {
            foreach ($spareparts as $sp) {
                /** @var BranchInventory|null $inv */
                $inv = $invMap[$br->id.':'.$sp->id] ?? null;
                $qty = $inv ? round((float) $inv->qty_on_hand, 2) : 0.0;
                $reserved = $inv ? round((float) $inv->qty_reserved, 2) : 0.0;
                $available = round($qty - $reserved, 2);
                $unitCost = $inv && (float) $inv->average_cost > 0 ? round((float) $inv->average_cost, 2) : round((float) $sp->cost_price, 2);
                $minStock = $inv ? round((float) $inv->min_stock, 2) : round((float) $sp->default_min_stock, 2);
                $val = round($qty * $unitCost, 2);
                $isZero = $qty <= 0.0;
                $isBelowMin = $available <= $minStock;

                $totalValue = round($totalValue + $val, 2);
                if ($isZero) {
                    $zeroBalanceCount++;
                }
                if ($isBelowMin) {
                    $belowMinCount++;
                }

                $rows[] = [
                    'branch_code' => $br->branch_code,
                    'branch_name' => $br->name,
                    'sku' => $sp->sku,
                    'sparepart_name' => $sp->name,
                    'unit' => $sp->unit,
                    'qty_on_hand' => $qty,
                    'qty_reserved' => $reserved,
                    'qty_available' => $available,
                    'unit_cost' => $unitCost,
                    'inventory_value' => $val,
                    'min_stock' => $minStock,
                    'is_below_min_stock' => $isBelowMin,
                    'is_zero_balance' => $isZero,
                    'updated_at' => ($inv?->updated_at ?? $sp->updated_at)?->toIso8601String(),
                ];
            }
        }

        return [
            'report_title' => 'Laporan Nilai Persediaan Suku Cadang Cabang',
            'summary' => [
                'total_rows' => count($rows),
                'total_inventory_value' => $totalValue,
                'below_min_stock_count' => $belowMinCount,
                'zero_balance_count' => $zeroBalanceCount,
            ],
            'items' => $rows,
        ];
    }

    /**
     * 5.3 Laporan Produktivitas Mekanik (tanpa menyamakan durasi WO dengan jam kerja efektif & tanpa ranking menyesatkan).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildMechanicProductivityReport(User $actor, array $filters = []): array
    {
        $tenantId = (int) $actor->tenant_id;
        $branchIds = $this->resolveAllowedBranchIds($actor, isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null);
        $mechanicFilterId = ! empty($filters['mechanic_id']) ? (int) $filters['mechanic_id'] : null;

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->startOfDay()
            : now()->startOfMonth()->startOfDay();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->endOfDay()
            : now()->endOfDay();

        $mechanics = User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereHas('roles', fn ($rq) => $rq->where('slug', 'mechanic'))
            ->when($mechanicFilterId !== null, fn ($q) => $q->where('id', $mechanicFilterId))
            ->when($branchIds !== null, fn ($uq) => $uq->whereHas('branches', fn ($bq) => $bq->whereIn('branches.id', $branchIds)))
            ->orderBy('name')
            ->get();

        $rows = [];
        foreach ($mechanics as $mech) {
            $assignments = $this->scopeBranches(
                MechanicAssignment::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('mechanic_id', $mech->id)
                    ->where('status', '!=', 'cancelled'),
                $branchIds
            )->whereBetween('created_at', [$dateFrom, $dateTo])->get();

            $logs = $this->scopeBranches(
                MechanicWorkLog::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('mechanic_id', $mech->id),
                $branchIds
            )->whereBetween('logged_at', [$dateFrom, $dateTo])->get();

            $woIds = $assignments->pluck('work_order_id')->unique()->values()->all();
            $qcReworksOnHandledWos = $woIds === []
                ? 0
                : QualityControl::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('work_order_id', $woIds)
                    ->where('result', 'failed_rework')
                    ->whereBetween('inspected_at', [$dateFrom, $dateTo])
                    ->count();

            $reworkFromAssignments = (int) $assignments->sum('rework_count');
            $startedCollection = $assignments->whereNotNull('started_at');
            $completedCollection = $assignments->where('status', 'completed');
            $incompleteTimingCount = $completedCollection->filter(fn ($a) => $a->started_at === null || (int) $a->actual_minutes <= 0)->count();

            $recordedMinutes = max(
                (int) $assignments->sum('actual_minutes'),
                (int) $logs->sum('duration_minutes')
            );

            $rows[] = [
                'mechanic_id' => $mech->id,
                'mechanic_name' => $mech->name,
                'work_orders_handled' => count($woIds),
                'assignments_total' => $assignments->count(),
                'completed_jobs' => $completedCollection->count(),
                'first_started_at' => $startedCollection->min('started_at')?->toIso8601String(),
                'last_completed_at' => $completedCollection->max('completed_at')?->toIso8601String(),
                'recorded_work_minutes' => $recordedMinutes,
                'qc_rework_count' => max($qcReworksOnHandledWos, $reworkFromAssignments),
                'incomplete_timing_records' => $incompleteTimingCount,
            ];
        }

        return [
            'report_title' => 'Laporan Produktivitas & Durasi Kerja Tercatat Mekanik',
            'disclaimer' => 'Durasi pengerjaan dihitung murni dari log waktu kerja tercatat mekanik (bukan selisih jam masuk-keluar Work Order). Sistem tidak menampilkan peringkat (ranking) otomatis apabila terdapat penugasan tanpa catatan jam mulai/selesai lengkap.',
            'period' => ['date_from' => $dateFrom->toDateString(), 'date_to' => $dateTo->toDateString()],
            'mechanics' => $rows,
        ];
    }

    /**
     * 5.4 Ekspor Laporan Lanjutan ke Excel (.xlsx), PDF (.pdf), atau CSV (.csv) dengan isolasi tenant & cabang ketat.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportAdvancedReport(User $actor, array $filters, string $reportType = 'summary', string $format = 'xlsx'): StreamedResponse
    {
        if ($format === 'csv' && $reportType === 'summary') {
            return $this->exportOperationalCsv($actor, $filters);
        }

        $tenant = Tenant::withoutGlobalScopes()->findOrFail($actor->tenant_id);
        $branchLabel = 'Seluruh Cabang Diizinkan';
        if (! empty($filters['branch_id'])) {
            $br = Branch::withoutGlobalScopes()->where('tenant_id', $tenant->id)->find((int) $filters['branch_id']);
            if ($br) {
                $branchLabel = "{$br->branch_code} - {$br->name}";
            }
        }

        $meta = [
            'Nama Bengkel' => $tenant->business_name ?: $tenant->name,
            'Identitas Cabang' => $branchLabel,
            'Tanggal Pembuatan' => now()->format('d/m/Y H:i:s'),
        ];

        if ($reportType === 'sparepart_gross_profit') {
            $rep = $this->buildSparepartGrossProfitReport($actor, $filters);
            $meta['Periode'] = "{$rep['period']['date_from']} s/d {$rep['period']['date_to']}";
            $meta['Metode Costing'] = $rep['costing_method'];
            $meta['Ringkasan Laba Kotor'] = 'Rp '.number_format($rep['summary']['sparepart_gross_profit'], 0, ',', '.').' (Bukan Laba Bersih)';
            $title = $rep['report_title'];
            $headers = ['No. Invoice', 'No. WO', 'Cabang', 'Tanggal', 'SKU', 'Nama Suku Cadang', 'Qty Bersih', 'Penjualan Bersih (Rp)', 'HPP Historis (Rp)', 'Laba Kotor (Rp)'];
            $rows = array_map(fn ($r) => [
                $r['invoice_number'],
                $r['wo_number'],
                $r['branch_name'],
                $r['issued_at'],
                $r['sku'],
                $r['item_name'],
                $r['qty_net_sold'],
                'Rp '.number_format($r['net_sales'], 0, ',', '.'),
                'Rp '.number_format($r['historical_cogs'], 0, ',', '.'),
                'Rp '.number_format($r['gross_profit'], 0, ',', '.'),
            ], $rep['details']);
            $baseName = 'laba-kotor-sparepart';
        } elseif ($reportType === 'stock_valuation') {
            $rep = $this->buildStockValuationReport($actor, $filters);
            $meta['Total Nilai Persediaan'] = 'Rp '.number_format($rep['summary']['total_inventory_value'], 0, ',', '.');
            $meta['Item Saldo Nol / Di Bawah Min'] = "{$rep['summary']['zero_balance_count']} item nol / {$rep['summary']['below_min_stock_count']} di bawah min";
            $title = $rep['report_title'];
            $headers = ['Cabang', 'SKU', 'Nama Item', 'Qty Fisik', 'HPP Satuan (Rp)', 'Nilai Persediaan (Rp)', 'Stok Min', 'Status Saldo', 'Diperbarui'];
            $rows = array_map(fn ($r) => [
                $r['branch_name'],
                $r['sku'],
                $r['sparepart_name'],
                $r['qty_on_hand'],
                'Rp '.number_format($r['unit_cost'], 0, ',', '.'),
                'Rp '.number_format($r['inventory_value'], 0, ',', '.'),
                $r['min_stock'],
                $r['is_zero_balance'] ? 'TANPA SALDO (0)' : ($r['is_below_min_stock'] ? 'DI BAWAH MIN' : 'AMAN'),
                $r['updated_at'] ? substr((string) $r['updated_at'], 0, 10) : '-',
            ], $rep['items']);
            $baseName = 'nilai-persediaan-stok';
        } elseif ($reportType === 'mechanic_productivity') {
            $rep = $this->buildMechanicProductivityReport($actor, $filters);
            $meta['Periode'] = "{$rep['period']['date_from']} s/d {$rep['period']['date_to']}";
            $meta['Catatan'] = $rep['disclaimer'];
            $title = $rep['report_title'];
            $headers = ['Nama Mekanik', 'WO Ditangani', 'Pekerjaan Selesai', 'Mulai Pertama', 'Selesai Terakhir', 'Durasi Tercatat (Menit)', 'Pengembalian QC (Rework)'];
            $rows = array_map(fn ($r) => [
                $r['mechanic_name'],
                $r['work_orders_handled'],
                $r['completed_jobs'],
                $r['first_started_at'] ? substr((string) $r['first_started_at'], 0, 16) : '-',
                $r['last_completed_at'] ? substr((string) $r['last_completed_at'], 0, 16) : '-',
                $r['recorded_work_minutes'],
                $r['qc_rework_count'],
            ], $rep['mechanics']);
            $baseName = 'produktivitas-mekanik';
        } else {
            $rep = $this->buildOperationalDashboard($actor, $filters);
            $meta['Periode'] = "{$rep['period']['date_from']} s/d {$rep['period']['date_to']}";
            $title = 'Ringkasan Laporan Operasional & Keuangan Cabang';
            $headers = ['Kategori', 'Indikator', 'Nilai'];
            $rows = [
                ['Penjualan Invoice Sah', 'Total Penjualan', 'Rp '.number_format($rep['revenue_summary']['total_invoiced_sales'], 0, ',', '.')],
                ['Penjualan Invoice Sah', 'Pendapatan Jasa', 'Rp '.number_format($rep['revenue_summary']['service_revenue'], 0, ',', '.')],
                ['Margin Suku Cadang', 'Laba Kotor Suku Cadang (Bukan Laba Bersih)', 'Rp '.number_format($rep['revenue_summary']['sparepart_gross_profit'], 0, ',', '.')],
                ['Rekonsiliasi DP', 'Kewajiban DP Belum Dialokasikan', 'Rp '.number_format($rep['dp_reconciliation']['dp_unallocated_liability_balance'], 0, ',', '.')],
                ['Piutang', 'Piutang Invoice Berjalan', 'Rp '.number_format($rep['payment_and_receivables']['active_receivables_total'], 0, ',', '.')],
            ];
            $baseName = 'ringkasan-operasional';
        }

        return $format === 'pdf'
            ? $this->exportService->downloadPdf('reports', $baseName, $title, $meta, $headers, $rows)
            : $this->exportService->downloadExcelXlsx('reports', $baseName, $title, $meta, $headers, $rows);
    }

    /**
     * PHASE 6E — Executive Business Intelligence & Analytics Dashboard (11 KPI konsisten & terverifikasi sumber transaksi).
     * ATURAN KETAT: Laba Kotor Suku Cadang WAJIB dibedakan tegas dari Laba Bersih; agregat lintas cabang tetap tunduk pada hak akses cabang & tenant!
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildExecutiveBiDashboard(User $actor, array $filters = []): array
    {
        $requestedBranchId = isset($filters['branch_id']) && $filters['branch_id'] !== ''
            ? (int) $filters['branch_id']
            : null;
        $allowedBranchIds = $this->resolveAllowedBranchIds($actor, $requestedBranchId);

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->startOfDay()
            : now()->startOfMonth();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->endOfDay()
            : now()->endOfDay();

        $woQuery = $this->scopeBranches(WorkOrder::query(), $allowedBranchIds)
            ->whereBetween('created_at', [$dateFrom, $dateTo]);
        $wos = $woQuery->get(['id', 'branch_id', 'vehicle_id', 'status', 'entered_at', 'completed_at']);

        $completedWos = $wos->filter(fn (WorkOrder $w) => $w->status === WorkOrderStatus::Completed->value && $w->entered_at && $w->completed_at);
        $avgCompletionHours = $completedWos->isNotEmpty()
            ? round($completedWos->avg(fn (WorkOrder $w) => max(0, $w->entered_at->diffInMinutes($w->completed_at) / 60)), 2)
            : 0.0;

        // Kendaraan yang kembali servis (>= 2 WO tidak dibatalkan dalam riwayat tenant pada cabang diizinkan)
        $nonCancelledVehicleCounts = $this->scopeBranches(WorkOrder::query(), $allowedBranchIds)
            ->where('status', '!=', WorkOrderStatus::Cancelled->value)
            ->selectRaw('vehicle_id, COUNT(*) as visit_count')
            ->groupBy('vehicle_id')
            ->get();
        $uniqueVehiclesServed = $nonCancelledVehicleCounts->count();
        $repeatVehiclesCount = $nonCancelledVehicleCounts->filter(fn ($row) => (int) $row->visit_count >= 2)->count();
        $repeatVehicleRatePct = $uniqueVehiclesServed > 0
            ? round(($repeatVehiclesCount / $uniqueVehiclesServed) * 100, 2)
            : 0.0;

        // Tingkat pembatalan booking
        $bookingsInPeriod = $this->scopeBranches(Booking::query(), $allowedBranchIds)
            ->whereBetween('booking_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get(['id', 'status']);
        $bookingsTotal = $bookingsInPeriod->count();
        $bookingsCancelled = $bookingsInPeriod->whereIn('status', ['cancelled', 'expired'])->count();
        $bookingCancellationRatePct = $bookingsTotal > 0
            ? round(($bookingsCancelled / $bookingsTotal) * 100, 2)
            : 0.0;

        // Invoice & performa per cabang + piutang armada
        $invoices = $this->scopeBranches(Invoice::query()->with('branch'), $allowedBranchIds)
            ->where('status', '!=', 'voided')
            ->whereBetween('issued_at', [$dateFrom, $dateTo])
            ->get();

        $fleetReceivables = round((float) $this->scopeBranches(Invoice::query(), $allowedBranchIds)
            ->where('status', '!=', 'voided')
            ->whereNotNull('fleet_company_id')
            ->sum('balance_due'), 2);

        $branchPerformance = $invoices->groupBy('branch_id')->map(function ($brInvoices, $bId) use ($wos): array {
            $branch = $brInvoices->first()?->branch;

            return [
                'branch_id' => (int) $bId,
                'branch_name' => $branch?->name ?? 'Cabang #'.$bId,
                'work_orders_count' => $wos->where('branch_id', (int) $bId)->count(),
                'invoices_count' => $brInvoices->count(),
                'service_revenue' => round((float) $brInvoices->sum('subtotal_services'), 2),
                'sparepart_revenue' => round((float) $brInvoices->sum('subtotal_parts') + (float) $brInvoices->sum('additional_fees'), 2),
                'total_transaction_value' => round((float) $brInvoices->sum('grand_total'), 2),
                'receivables_balance' => round((float) $brInvoices->sum('balance_due'), 2),
            ];
        })->sortByDesc('total_transaction_value')->values()->all();

        $grossProfitRep = $this->buildSparepartGrossProfitReport($actor, $filters);
        $stockValRep = $this->buildStockValuationReport($actor, $filters);
        $mechProdRep = $this->buildMechanicProductivityReport($actor, $filters);

        return [
            'period' => [
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
            ],
            'disclaimer' => 'Laba Kotor Suku Cadang (Sparepart Gross Profit) BUKAN Laba Bersih karena biaya operasional bengkel (gaji, sewa, utilitas) tidak dicatat dalam modul ini.',
            'kpis' => [
                'work_orders_count' => $wos->count(),
                'completed_work_orders_count' => $completedWos->count(),
                'avg_work_order_completion_hours' => $avgCompletionHours,
                'service_revenue' => round((float) $invoices->sum('subtotal_services'), 2),
                'sparepart_revenue' => round((float) $invoices->sum('subtotal_parts') + (float) $invoices->sum('additional_fees'), 2),
                'total_invoiced_value' => round((float) $invoices->sum('grand_total'), 2),
                'sparepart_gross_profit' => $grossProfitRep['summary']['sparepart_gross_profit'],
                'inventory_valuation_total' => $stockValRep['summary']['total_inventory_value'],
                'repeat_service_vehicles_count' => $repeatVehiclesCount,
                'repeat_service_vehicle_rate_pct' => $repeatVehicleRatePct,
                'booking_cancellation_rate_pct' => $bookingCancellationRatePct,
                'fleet_receivables_total' => $fleetReceivables,
                'mechanics_active_count' => count($mechProdRep['mechanics']),
            ],
            'branch_performance' => $branchPerformance,
            'mechanic_productivity_summary' => $mechProdRep['mechanics'],
        ];
    }

    /**
     * @return list<int>|null  null berarti seluruh cabang pada tenant ini (khusus Owner)
     */
    private function resolveAllowedBranchIds(User $actor, ?int $requestedBranchId): ?array
    {
        if ($requestedBranchId !== null) {
            $branch = Branch::withoutGlobalScopes()->find($requestedBranchId);
            if (! $branch || (int) $branch->tenant_id !== (int) $actor->tenant_id || ! $actor->canAccessBranch($branch)) {
                throw new AuthorizationException('Anda tidak memiliki izin melihat laporan untuk cabang yang dipilih.');
            }

            return [$requestedBranchId];
        }

        if ($actor->isOwner()) {
            return null;
        }

        return $actor->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function scopeBranches(Builder $query, ?array $branchIds): Builder
    {
        if ($branchIds === null) {
            return $query;
        }

        if ($branchIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('branch_id', $branchIds);
    }
}
