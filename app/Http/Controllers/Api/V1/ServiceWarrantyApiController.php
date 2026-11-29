<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\FleetUser;
use App\Models\ServiceWarranty;
use App\Models\WarrantyClaim;
use App\Models\WorkOrder;
use App\Services\Warranty\ServiceWarrantyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class ServiceWarrantyApiController extends ApiController
{
    public function __construct(
        private readonly ServiceWarrantyService $warrantyService,
    ) {}

    public function settings(Request $request): JsonResponse
    {
        $settings = $this->warrantyService->getOrCreateSettings($request->user()->tenant_id);

        return $this->success($settings, 'Pengaturan kebijakan garansi servis berhasil dimuat.');
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'default_duration_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'default_km_limit' => ['nullable', 'integer', 'min:1', 'max:200000'],
            'coverage_terms' => ['nullable', 'string', 'max:3000'],
            'exclusions_notes' => ['nullable', 'string', 'max:3000'],
            'auto_issue_on_wo_complete' => ['nullable', 'boolean'],
        ]);

        $updated = $this->warrantyService->updateSettings($request->user(), $validated);

        return $this->success($updated, 'Kebijakan garansi servis bengkel berhasil diperbarui.');
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = ServiceWarranty::query()->with(['workOrder', 'vehicle', 'customer', 'claims.reworkWorkOrder']);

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
            abort(403, 'Anda tidak memiliki izin melihat daftar garansi servis.');
        }

        if ($status = $request->query('status')) {
            $query->where('status', (string) $status);
        }

        if ($vehicleId = $request->query('vehicle_id')) {
            $query->where('vehicle_id', (int) $vehicleId);
        }

        $items = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar garansi servis berhasil dimuat.');
    }

    public function storeForWorkOrder(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('update', $workOrder);

        $validated = $request->validate([
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'km_limit' => ['nullable', 'integer', 'min:1', 'max:200000'],
            'start_date' => ['nullable', 'date'],
            'covered_work_order_item_ids' => ['nullable', 'array'],
            'covered_work_order_item_ids.*' => ['integer'],
            'terms_notes' => ['nullable', 'string', 'max:3000'],
            'exclusions_notes' => ['nullable', 'string', 'max:3000'],
            'force_issue' => ['nullable', 'boolean'],
        ]);

        $warranty = $this->warrantyService->issueForWorkOrder($request->user(), $workOrder, $validated);

        return $this->success($warranty, 'Garansi servis berhasil diterbitkan untuk Work Order.', 201);
    }

    public function submitClaim(Request $request, ServiceWarranty $warranty): JsonResponse
    {
        $validated = $request->validate([
            'customer_complaint' => ['required', 'string', 'max:2000'],
            'claimed_odometer' => ['nullable', 'integer', 'min:0'],
        ]);

        $claim = $this->warrantyService->submitClaim($request->user(), $warranty, $validated);

        return $this->success($claim, 'Klaim garansi servis berhasil diajukan.', 201);
    }

    public function inspectClaim(Request $request, WarrantyClaim $claim): JsonResponse
    {
        $validated = $request->validate([
            'inspection_notes' => ['required', 'string', 'max:2000'],
        ]);

        $updated = $this->warrantyService->inspectClaim($request->user(), $claim, $validated);

        return $this->success($updated, 'Hasil pemeriksaan klaim garansi berhasil dicatat.');
    }

    public function decideClaim(Request $request, WarrantyClaim $claim): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->warrantyService->decideClaim($request->user(), $claim, $validated);

        return $this->success($updated, $updated->status === 'approved' ? 'Klaim garansi disetujui.' : 'Klaim garansi ditolak.');
    }

    public function createReworkWorkOrder(Request $request, WarrantyClaim $claim): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'internal_labor_cost' => ['nullable', 'numeric', 'min:0'],
            'rework_items' => ['nullable', 'array'],
            'rework_items.*.item_type' => ['required_with:rework_items', Rule::in(['service', 'sparepart'])],
            'rework_items.*.sparepart_id' => ['nullable', 'integer'],
            'rework_items.*.item_name' => ['nullable', 'string', 'max:180'],
            'rework_items.*.qty' => ['nullable', 'numeric', 'min:0.01'],
            'rework_items.*.internal_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $reworkWo = $this->warrantyService->createReworkWorkOrder($request->user(), $claim, $validated);

        return $this->success($reworkWo, 'Work Order perbaikan ulang klaim garansi berhasil dibuat.', 201);
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermissionTo('reports.view') && ! $user->hasPermissionTo('work_orders.view')) {
            abort(403, 'Anda tidak memiliki izin melihat ringkasan biaya klaim garansi.');
        }

        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;

        return $this->success(
            $this->warrantyService->buildWarrantySummary($user, $branchId),
            'Ringkasan garansi & beban rework internal berhasil dimuat.'
        );
    }
}
