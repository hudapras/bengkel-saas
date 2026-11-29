<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Reporting\ReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportApiController extends ApiController
{
    public function __construct(
        private readonly ReportingService $reportingService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $data = $this->reportingService->buildOperationalDashboard($request->user(), $validated);

        return $this->success($data, 'Laporan operasional berhasil dimuat.');
    }

    public function sparepartGrossProfit(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'sparepart_id' => ['nullable', 'integer'],
        ]);

        return $this->success(
            $this->reportingService->buildSparepartGrossProfitReport($request->user(), $validated),
            'Laporan laba kotor suku cadang berhasil dimuat.'
        );
    }

    public function stockValuation(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'sparepart_id' => ['nullable', 'integer'],
        ]);

        return $this->success(
            $this->reportingService->buildStockValuationReport($request->user(), $validated),
            'Laporan nilai persediaan stok berhasil dimuat.'
        );
    }

    public function mechanicProductivity(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'mechanic_id' => ['nullable', 'integer'],
        ]);

        return $this->success(
            $this->reportingService->buildMechanicProductivityReport($request->user(), $validated),
            'Laporan produktivitas mekanik berhasil dimuat.'
        );
    }

    public function executiveBi(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        return $this->success(
            $this->reportingService->buildExecutiveBiDashboard($request->user(), $validated),
            'Dashboard Business Intelligence & Analytics berhasil dimuat.'
        );
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'sparepart_id' => ['nullable', 'integer'],
            'mechanic_id' => ['nullable', 'integer'],
            'report_type' => ['nullable', Rule::in(['summary', 'sparepart_gross_profit', 'stock_valuation', 'mechanic_productivity'])],
            'format' => ['nullable', Rule::in(['csv', 'xlsx', 'pdf'])],
        ]);

        return $this->reportingService->exportAdvancedReport(
            $request->user(),
            $validated,
            $validated['report_type'] ?? 'summary',
            $validated['format'] ?? 'csv'
        );
    }
}
