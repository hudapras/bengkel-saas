<?php

namespace App\Services\Inventory;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Platform\FeatureFlagService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;

class StockForecastService
{
    public const FEATURE_FLAG = 'v2_stock_forecast';

    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
    ) {}

    /**
     * V2-12: Menghasilkan rekomendasi jumlah pemesanan stok per cabang berbasis histori pemakaian valid.
     * ATURAN KETAT: Tidak membuat data palsu dan TIDAK membuat PO otomatis tanpa persetujuan pengguna.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function recommendBranchOrders(User $actor, int $branchId, array $options = []): array
    {
        $this->assertAuthorizedAndEnabled($actor, $branchId);

        $windowDays = max(7, min(365, (int) ($options['window_days'] ?? 60)));
        $leadTimeDays = max(1, min(60, (int) ($options['lead_time_days'] ?? 7)));
        $reviewPeriodDays = max(1, min(60, (int) ($options['review_period_days'] ?? 14)));
        $safetyFactor = max(1.0, min(2.0, (float) ($options['safety_factor'] ?? 1.2)));

        $periodEnd = now();
        $periodStart = now()->subDays($windowDays);

        $inventories = BranchInventory::withoutGlobalScopes()
            ->with('sparepart')
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->orderBy('sparepart_id')
            ->get();

        $movements = StockMovement::withoutGlobalScopes()
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->whereIn('movement_type', ['wo_consume', 'wo_return'])
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->get()
            ->groupBy('sparepart_id');

        $openPoIds = \App\Models\PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->whereIn('status', ['ordered', 'partially_received'])
            ->pluck('id')
            ->all();

        $inTransitByPart = PurchaseOrderItem::withoutGlobalScopes()
            ->whereIn('purchase_order_id', $openPoIds ?: [0])
            ->get()
            ->groupBy('sparepart_id')
            ->map(fn ($items) => round((float) $items->sum(fn ($it) => max(0, (float) $it->qty_ordered - (float) $it->qty_received)), 2));

        $recommendations = [];
        foreach ($inventories as $inv) {
            $part = $inv->sparepart;
            if (! $part) {
                continue;
            }

            $partMovements = $movements->get($part->id, collect());
            $consumed = (float) $partMovements->where('movement_type', 'wo_consume')->sum(fn ($m) => abs((float) $m->qty_change));
            $returned = (float) $partMovements->where('movement_type', 'wo_return')->sum(fn ($m) => abs((float) $m->qty_change));
            $netUsed = max(0.0, round($consumed - $returned, 2));
            $txCount = $partMovements->where('movement_type', 'wo_consume')->count();

            $qtyAvailable = max(0.0, round((float) $inv->qty_on_hand - (float) $inv->qty_reserved, 2));
            $qtyInTransit = (float) ($inTransitByPart->get($part->id, 0.0));
            $minStock = (float) $inv->min_stock;

            $dailyRate = $windowDays > 0 ? round($netUsed / $windowDays, 4) : 0.0;
            $coverageDays = $leadTimeDays + $reviewPeriodDays;
            $projectedDemand = (int) ceil($dailyRate * $coverageDays * $safetyFactor);

            // Jika histori belum mencukupi (0 pemakaian), rujuk ke min_stock tanpa mengarang pola permintaan!
            $confidence = match (true) {
                $txCount >= 10 && $windowDays >= 30 => 'high',
                $txCount >= 3 => 'medium',
                default => 'low',
            };

            $targetStock = $netUsed > 0 ? max($projectedDemand, (int) ceil($minStock)) : (int) ceil($minStock);
            $recommendedOrderQty = max(0, (int) ceil($targetStock - ($qtyAvailable + $qtyInTransit)));

            $basisText = $netUsed > 0
                ? "Pemakaian bersih {$netUsed} {$part->unit} dalam {$windowDays} hari ({$txCount} transaksi), rata-rata {$dailyRate}/hari untuk cakupan {$coverageDays} hari (faktor pengaman {$safetyFactor}x); tersedia {$qtyAvailable}, dalam perjalanan {$qtyInTransit}."
                : "Belum ada histori pemakaian pada jendela {$windowDays} hari terakhir (tingkat kepercayaan rendah); rekomendasi mengacu pada batas stok minimum cabang ({$minStock} {$part->unit}).";

            $recommendations[] = [
                'sparepart_id' => $part->id,
                'sku' => $part->sku,
                'sparepart_name' => $part->name,
                'unit' => $part->unit,
                'qty_on_hand' => (float) $inv->qty_on_hand,
                'qty_reserved' => (float) $inv->qty_reserved,
                'qty_available' => $qtyAvailable,
                'qty_in_transit' => $qtyInTransit,
                'min_stock' => $minStock,
                'historical_net_consumed' => $netUsed,
                'historical_transactions_count' => $txCount,
                'daily_usage_rate' => $dailyRate,
                'projected_demand_qty' => $projectedDemand,
                'recommended_order_qty' => $recommendedOrderQty,
                'confidence_level' => $confidence,
                'basis_explanation' => $basisText,
            ];
        }

        return [
            'branch_id' => $branchId,
            'auto_create_po' => false,
            'user_approval_required' => true,
            'period' => [
                'window_days' => $windowDays,
                'date_from' => $periodStart->toDateString(),
                'date_to' => $periodEnd->toDateString(),
                'lead_time_days' => $leadTimeDays,
                'review_period_days' => $reviewPeriodDays,
                'safety_factor' => $safetyFactor,
            ],
            'summary' => [
                'items_evaluated' => count($recommendations),
                'items_recommended_to_order' => count(array_filter($recommendations, fn (array $r) => $r['recommended_order_qty'] > 0)),
                'low_confidence_items' => count(array_filter($recommendations, fn (array $r) => $r['confidence_level'] === 'low')),
            ],
            'recommendations' => $recommendations,
        ];
    }

    /**
     * Evaluasi akurasi holdout: membandingkan kesalahan prediksi (MAE), stockout, dan overstock
     * antara peramalan histori vs aturan min_stock statis pada periode evaluasi yang tidak dipakai membangun prediksi.
     *
     * @return array<string, mixed>
     */
    public function evaluateHoldoutAccuracy(User $actor, int $branchId, int $trainDays = 60, int $holdoutDays = 30): array
    {
        $this->assertAuthorizedAndEnabled($actor, $branchId);

        $holdoutEnd = now();
        $holdoutStart = now()->subDays($holdoutDays);
        $trainStart = $holdoutStart->copy()->subDays($trainDays);

        $inventories = BranchInventory::withoutGlobalScopes()
            ->with('sparepart')
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->get();

        $trainMovements = StockMovement::withoutGlobalScopes()
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->whereIn('movement_type', ['wo_consume', 'wo_return'])
            ->where('created_at', '>=', $trainStart)
            ->where('created_at', '<', $holdoutStart)
            ->get()
            ->groupBy('sparepart_id');

        $holdoutMovements = StockMovement::withoutGlobalScopes()
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->whereIn('movement_type', ['wo_consume', 'wo_return'])
            ->whereBetween('created_at', [$holdoutStart, $holdoutEnd])
            ->get()
            ->groupBy('sparepart_id');

        $forecastAbsErrors = [];
        $minStockAbsErrors = [];
        $forecastStockouts = 0;
        $minStockStockouts = 0;
        $forecastOverstockQty = 0.0;
        $minStockOverstockQty = 0.0;
        $evaluatedWithActualHoldout = 0;

        foreach ($inventories as $inv) {
            $tRows = $trainMovements->get($inv->sparepart_id, collect());
            $hRows = $holdoutMovements->get($inv->sparepart_id, collect());

            $trainNet = max(0.0, (float) $tRows->where('movement_type', 'wo_consume')->sum(fn ($m) => abs((float) $m->qty_change))
                - (float) $tRows->where('movement_type', 'wo_return')->sum(fn ($m) => abs((float) $m->qty_change)));
            $actualHoldout = max(0.0, (float) $hRows->where('movement_type', 'wo_consume')->sum(fn ($m) => abs((float) $m->qty_change))
                - (float) $hRows->where('movement_type', 'wo_return')->sum(fn ($m) => abs((float) $m->qty_change)));

            if ($actualHoldout > 0 || $trainNet > 0) {
                $evaluatedWithActualHoldout++;
            }

            $predictedHoldout = round(($trainNet / max(1, $trainDays)) * $holdoutDays, 2);
            $baselineMinStock = (float) $inv->min_stock;

            $forecastAbsErrors[] = abs($predictedHoldout - $actualHoldout);
            $minStockAbsErrors[] = abs($baselineMinStock - $actualHoldout);

            if ($predictedHoldout < $actualHoldout) {
                $forecastStockouts++;
            } else {
                $forecastOverstockQty += ($predictedHoldout - $actualHoldout);
            }

            if ($baselineMinStock < $actualHoldout) {
                $minStockStockouts++;
            } else {
                $minStockOverstockQty += ($baselineMinStock - $actualHoldout);
            }
        }

        $n = max(1, count($forecastAbsErrors));
        $forecastMae = round(array_sum($forecastAbsErrors) / $n, 2);
        $minStockMae = round(array_sum($minStockAbsErrors) / $n, 2);
        $isMoreAccurate = $evaluatedWithActualHoldout > 0 && $forecastMae < $minStockMae;

        return [
            'branch_id' => $branchId,
            'train_window' => [$trainStart->toDateString(), $holdoutStart->toDateString()],
            'holdout_window' => [$holdoutStart->toDateString(), $holdoutEnd->toDateString()],
            'items_with_usage_data' => $evaluatedWithActualHoldout,
            'forecast_metrics' => [
                'mae' => $forecastMae,
                'stockout_items' => $forecastStockouts,
                'overstock_total_qty' => round($forecastOverstockQty, 2),
            ],
            'static_min_stock_metrics' => [
                'mae' => $minStockMae,
                'stockout_items' => $minStockStockouts,
                'overstock_total_qty' => round($minStockOverstockQty, 2),
            ],
            'is_forecast_more_accurate' => $isMoreAccurate,
            'honest_verdict' => $evaluatedWithActualHoldout === 0
                ? 'Data historis belum tersedia untuk membuktikan keunggulan prediksi dibandingkan aturan stok minimum.'
                : ($isMoreAccurate
                    ? "Prediksi historis memiliki MAE lebih rendah ({$forecastMae}) dibanding stok minimum statis ({$minStockMae}) pada periode holdout."
                    : "Prediksi historis (MAE {$forecastMae}) belum terbukti lebih akurat dari stok minimum statis (MAE {$minStockMae}); gunakan hanya sebagai referensi pendukung."),
        ];
    }

    private function assertAuthorizedAndEnabled(User $actor, int $branchId): void
    {
        if (! $this->featureFlagService->isEnabled(self::FEATURE_FLAG, $actor->tenant_id)) {
            throw new AuthorizationException('Fitur Perkiraan Stok (V2-12) belum diaktifkan untuk tenant ini.');
        }

        if (! $actor->hasPermissionTo('purchasing.view') && ! $actor->hasPermissionTo('spareparts.view')) {
            throw new AuthorizationException('Anda tidak memiliki izin mengakses fitur Perkiraan Stok.');
        }

        $branch = Branch::withoutGlobalScopes()->find($branchId);
        if (! $branch || (int) $branch->tenant_id !== (int) $actor->tenant_id || ! $actor->canAccessBranch($branch)) {
            throw new AuthorizationException('Anda tidak memiliki akses pada cabang yang diminta.');
        }
    }
}
