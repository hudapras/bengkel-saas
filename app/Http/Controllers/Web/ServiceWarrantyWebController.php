<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FleetUser;
use App\Models\ServiceWarranty;
use App\Models\WarrantyClaim;
use App\Models\WorkOrder;
use App\Services\Warranty\ServiceWarrantyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceWarrantyWebController extends Controller
{
    public function __construct(
        private readonly ServiceWarrantyService $warrantyService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $query = ServiceWarranty::query()->with(['workOrder', 'vehicle', 'customer', 'branch', 'claims.reworkWorkOrder']);

        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where(function ($fq) use ($user): void {
                $fq->where('fleet_company_id', $user->fleet_company_id ?? 0)
                    ->orWhereIn('fleet_company_id', FleetUser::withoutGlobalScopes()
                        ->where('user_id', $user->id)
                        ->where('is_active', true)
                        ->pluck('fleet_company_id'));
            });
        } elseif (! $user->hasPermissionTo('work_orders.view')) {
            abort(403, 'Anda tidak memiliki izin melihat halaman Garansi Servis.');
        }

        $warranties = $query->latest('id')->paginate(15)->withQueryString();
        $settings = $this->warrantyService->getOrCreateSettings($user->tenant_id);
        $summary = (! $user->isCustomer() && ! $user->isFleetManager())
            ? $this->warrantyService->buildWarrantySummary($user)
            : null;

        $eligibleWorkOrders = (! $user->isCustomer() && ! $user->isFleetManager())
            ? WorkOrder::query()
                ->where('is_warranty_rework', false)
                ->where('has_approved_estimate', true)
                ->whereDoesntHave('serviceWarranty')
                ->latest('id')
                ->limit(40)
                ->get()
            : collect();

        return view('warranties.index', compact('warranties', 'settings', 'summary', 'eligibleWorkOrders'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'default_duration_days' => ['required', 'integer', 'min:1', 'max:730'],
            'default_km_limit' => ['nullable', 'integer', 'min:1', 'max:200000'],
            'coverage_terms' => ['nullable', 'string', 'max:3000'],
            'exclusions_notes' => ['nullable', 'string', 'max:3000'],
            'auto_issue_on_wo_complete' => ['nullable', 'boolean'],
        ]);

        $validated['is_enabled'] = $request->boolean('is_enabled');
        $validated['auto_issue_on_wo_complete'] = $request->boolean('auto_issue_on_wo_complete');

        $this->warrantyService->updateSettings($request->user(), $validated);

        return back()->with('status', 'Kebijakan garansi servis berhasil diperbarui.');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'work_order_id' => ['required', 'integer'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'km_limit' => ['nullable', 'integer', 'min:1', 'max:200000'],
            'terms_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $wo = WorkOrder::query()->findOrFail((int) $validated['work_order_id']);
        $this->authorize('update', $wo);

        $warranty = $this->warrantyService->issueForWorkOrder($request->user(), $wo, $validated);

        return back()->with('status', "Sertifikat garansi {$warranty->warranty_number} berhasil diterbitkan untuk WO {$wo->wo_number}.");
    }

    public function submitClaim(Request $request, ServiceWarranty $warranty): RedirectResponse
    {
        $validated = $request->validate([
            'customer_complaint' => ['required', 'string', 'max:2000'],
            'claimed_odometer' => ['nullable', 'integer', 'min:0'],
        ]);

        $claim = $this->warrantyService->submitClaim($request->user(), $warranty, $validated);

        return back()->with('status', "Klaim garansi {$claim->claim_number} berhasil diajukan.");
    }

    public function inspectClaim(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'inspection_notes' => ['required', 'string', 'max:2000'],
        ]);

        $this->warrantyService->inspectClaim($request->user(), $claim, $validated);

        return back()->with('status', 'Catatan pemeriksaan klaim garansi berhasil disimpan.');
    }

    public function decideClaim(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->warrantyService->decideClaim($request->user(), $claim, $validated);

        return back()->with('status', $updated->status === 'approved' ? 'Klaim garansi telah disetujui.' : 'Klaim garansi telah ditolak beserta alasan resmi.');
    }

    public function createRework(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'internal_labor_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $reworkWo = $this->warrantyService->createReworkWorkOrder($request->user(), $claim, $validated);

        return redirect()->route('work-orders.show', $reworkWo)->with('status', "Work Order Rework Garansi {$reworkWo->wo_number} berhasil dibuat (Rp 0 beban pelanggan).");
    }
}
