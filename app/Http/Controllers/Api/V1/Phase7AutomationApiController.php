<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AiAssistantSuggestion;
use App\Models\FleetCompany;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierOrderSync;
use App\Models\WorkOrder;
use App\Services\Ai\AiAssistantService;
use App\Services\Fleet\FleetAnalyticsService;
use App\Services\Inventory\StockForecastService;
use App\Services\Purchasing\SupplierIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class Phase7AutomationApiController extends ApiController
{
    public function __construct(
        private readonly StockForecastService $stockForecastService,
        private readonly FleetAnalyticsService $fleetAnalyticsService,
        private readonly AiAssistantService $aiAssistantService,
        private readonly SupplierIntegrationService $supplierIntegrationService,
    ) {}

    public function stockForecast(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'window_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'lead_time_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'review_period_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'safety_factor' => ['nullable', 'numeric', 'min:1', 'max:2'],
        ]);

        $data = $this->stockForecastService->recommendBranchOrders(
            $request->user(),
            (int) $validated['branch_id'],
            $validated,
        );

        return $this->success($data, 'Rekomendasi perkiraan stok cabang berhasil dimuat (tanpa pembuatan PO otomatis).');
    }

    public function stockForecastAccuracy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'train_days' => ['nullable', 'integer', 'min:7', 'max:180'],
            'holdout_days' => ['nullable', 'integer', 'min:7', 'max:90'],
        ]);

        $data = $this->stockForecastService->evaluateHoldoutAccuracy(
            $request->user(),
            (int) $validated['branch_id'],
            (int) ($validated['train_days'] ?? 60),
            (int) ($validated['holdout_days'] ?? 30),
        );

        return $this->success($data, 'Hasil evaluasi akurasi holdout perkiraan stok berhasil dimuat.');
    }

    public function fleetAnalytics(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('view', $fleetCompany);

        $validated = $request->validate([
            'fleet_division_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $data = $this->fleetAnalyticsService->buildAdvancedAnalytics($request->user(), $fleetCompany, $validated);

        return $this->success($data, 'Analisis armada lanjutan berhasil dimuat.');
    }

    public function generateAiAdvisory(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        $suggestion = $this->aiAssistantService->generateForWorkOrder($request->user(), $workOrder);

        return $this->success([
            'advisory_label' => AiAssistantService::ADVISORY_LABEL,
            'auto_mutation_allowed' => false,
            'suggestion' => $suggestion,
        ], 'Saran awal AI berhasil dibuat (bersifat saran baca-saja dan wajib dievaluasi mekanik).', 201);
    }

    public function recordAiFeedback(Request $request, AiAssistantSuggestion $suggestion): JsonResponse
    {
        $validated = $request->validate([
            'feedback_status' => ['required', Rule::in(['accepted', 'rejected', 'corrected'])],
            'feedback_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->aiAssistantService->recordFeedback(
            $request->user(),
            $suggestion,
            $validated['feedback_status'],
            $validated['feedback_notes'] ?? null,
        );

        return $this->success($updated, 'Feedback evaluasi mekanik terhadap saran AI berhasil dicatat.');
    }

    public function upsertSupplierSkuMapping(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'sparepart_id' => ['required', 'integer'],
            'supplier_sku' => ['required', 'string', 'max:80'],
            'supplier_unit' => ['nullable', 'string', 'max:30'],
            'conversion_factor' => ['nullable', 'numeric', 'min:0.0001'],
            'supplier_unit_price' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $mapping = $this->supplierIntegrationService->upsertSkuMapping($request->user(), $supplier, $validated);

        return $this->success($mapping, 'Pemetaan SKU & satuan pemasok berhasil disimpan.', 201);
    }

    public function dispatchPurchaseOrderToSupplier(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'simulate_timeout' => ['nullable', 'boolean'],
        ]);

        $sync = $this->supplierIntegrationService->dispatchPurchaseOrder($request->user(), $purchaseOrder, $validated);

        return $this->success($sync, $sync->sync_status === 'synced'
            ? 'Pesanan pembelian berhasil disinkronkan ke adapter pemasok (stok hanya bertambah via GRN).'
            : 'Sinkronisasi ke pemasok gagal sementara; pesanan pembelian lokal tetap aman.');
    }

    public function reconcileSupplierOrder(Request $request, SupplierOrderSync $sync): JsonResponse
    {
        $validated = $request->validate([
            'simulated_supplier_status' => ['nullable', 'string', 'max:40'],
        ]);

        $reconciled = $this->supplierIntegrationService->reconcileStatus(
            $request->user(),
            $sync,
            $validated['simulated_supplier_status'] ?? null,
        );

        return $this->success($reconciled, 'Rekonsiliasi status pesanan dengan pemasok selesai dijalankan.');
    }
}
