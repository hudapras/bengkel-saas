<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\Reporting\ReportingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportWebController extends Controller
{
    public function __construct(
        private readonly ReportingService $reportingService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('reports.view'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'sparepart_id' => ['nullable', 'integer'],
            'mechanic_id' => ['nullable', 'integer'],
        ]);

        $report = $this->reportingService->buildOperationalDashboard($user, $validated);
        $grossProfitReport = $this->reportingService->buildSparepartGrossProfitReport($user, $validated);
        $stockValuationReport = $this->reportingService->buildStockValuationReport($user, $validated);
        $mechanicProductivityReport = $this->reportingService->buildMechanicProductivityReport($user, $validated);

        $branches = $user->isOwner()
            ? Branch::query()->orderBy('name')->get()
            : $user->branches()->orderBy('branches.name')->get();

        $spareparts = Sparepart::query()->where('is_active', true)->orderBy('sku')->limit(200)->get();
        $mechanics = User::query()->forCurrentTenant()->whereHas('roles', fn ($q) => $q->where('slug', 'mechanic'))->orderBy('name')->get();

        return view('reports.index', compact(
            'report',
            'grossProfitReport',
            'stockValuationReport',
            'mechanicProductivityReport',
            'branches',
            'spareparts',
            'mechanics'
        ));
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('reports.view'), 403);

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
            $user,
            $validated,
            $validated['report_type'] ?? 'summary',
            $validated['format'] ?? 'csv'
        );
    }
}
