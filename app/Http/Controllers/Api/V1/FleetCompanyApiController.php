<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\FleetCompany;
use App\Models\Vehicle;
use App\Services\Fleet\FleetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FleetCompanyApiController extends ApiController
{
    public function __construct(
        private readonly FleetService $fleetService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', FleetCompany::class);
        $user = $request->user();

        $query = FleetCompany::query()->withCount(['vehicles', 'workOrders', 'divisions']);

        if ($user->isFleetManager()) {
            $query->where(function ($q) use ($user): void {
                $q->where('id', $user->fleet_company_id ?? 0)
                    ->orWhereHas('fleetUsers', fn ($fq) => $fq->where('user_id', $user->id)->where('is_active', true));
            });
        }

        $items = $query->orderBy('name')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar perusahaan armada berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', FleetCompany::class);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:180'],
            'npwp' => ['nullable', 'string', 'max:50'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'approval_limit_amount' => ['nullable', 'numeric', 'min:0'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $company = $this->fleetService->createCompany($validated);

        return $this->success($company, 'Perusahaan armada berhasil didaftarkan.', 201);
    }

    public function show(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('view', $fleetCompany);
        $divisionId = $request->filled('fleet_division_id') ? (int) $request->query('fleet_division_id') : null;
        $effectiveDivisionId = $this->fleetService->assertAuthorizedForFleetDivision($request->user(), $fleetCompany, $divisionId);

        $fleetCompany->load([
            'divisions',
            'approvalTiers.approver',
            'vehicles' => fn ($vq) => $effectiveDivisionId !== null ? $vq->where('fleet_division_id', $effectiveDivisionId) : $vq,
            'vehicles.vehicleType',
            'vehicles.fleetDivision',
            'fleetUsers.user',
            'fleetUsers.division',
            'placementHistories.fromDivision',
            'placementHistories.toDivision',
        ]);
        $summary = $this->fleetService->buildConsolidatedSummary($fleetCompany, $effectiveDivisionId);

        return $this->success([
            'company' => $fleetCompany,
            'consolidated_summary' => $summary,
        ], 'Detail & rekap tagihan perusahaan armada berhasil dimuat.');
    }

    public function update(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:180'],
            'npwp' => ['nullable', 'string', 'max:50'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'approval_limit_amount' => ['nullable', 'numeric', 'min:0'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $updated = $this->fleetService->updateCompany($fleetCompany, $validated);

        return $this->success($updated, 'Data perusahaan armada berhasil diperbarui.');
    }

    public function storeDivision(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $division = $this->fleetService->upsertDivision($fleetCompany, $validated);

        return $this->success($division, 'Divisi perusahaan armada berhasil disimpan.', 201);
    }

    public function storeApprovalTier(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'tier_level' => ['required', 'integer', 'min:1', 'max:5'],
            'tier_name' => ['required', 'string', 'max:120'],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'required_fleet_role' => ['nullable', 'string', 'max:40'],
            'approver_user_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tier = $this->fleetService->upsertApprovalTier($fleetCompany, $validated);

        return $this->success($tier, 'Level persetujuan bertingkat armada berhasil disimpan.', 201);
    }

    public function upsertPic(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'fleet_division_id' => ['nullable', 'integer'],
            'fleet_role' => ['required', Rule::in(['pic_approver', 'viewer', 'driver'])],
            'can_approve_estimate' => ['nullable', 'boolean'],
            'approval_limit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $pic = $this->fleetService->upsertFleetUser($fleetCompany, $validated);

        return $this->success($pic, 'Otorisasi pengguna perusahaan armada berhasil disimpan.');
    }

    public function attachVehicle(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'fleet_division_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $vehicle = Vehicle::query()->findOrFail((int) $validated['vehicle_id']);
        $updated = $this->fleetService->assignVehicle(
            company: $fleetCompany,
            vehicle: $vehicle,
            divisionId: ! empty($validated['fleet_division_id']) ? (int) $validated['fleet_division_id'] : null,
            notes: $validated['notes'] ?? null,
        );

        return $this->success($updated, 'Unit kendaraan & penempatan divisi armada berhasil disimpan.');
    }

    public function monthlyStatement(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('view', $fleetCompany);

        $validated = $request->validate([
            'period_ym' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'fleet_division_id' => ['nullable', 'integer'],
        ]);

        $stmt = $this->fleetService->buildMonthlyBillingStatement(
            actor: $request->user(),
            company: $fleetCompany,
            periodYm: $validated['period_ym'] ?? now()->format('Y-m'),
            divisionId: isset($validated['fleet_division_id']) ? (int) $validated['fleet_division_id'] : null,
        );

        return $this->success($stmt, 'Monthly Billing Statement armada berhasil dimuat.');
    }

    public function exportMonthlyStatement(Request $request, FleetCompany $fleetCompany): StreamedResponse
    {
        $this->authorize('view', $fleetCompany);

        $validated = $request->validate([
            'period_ym' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'fleet_division_id' => ['nullable', 'integer'],
            'format' => ['nullable', Rule::in(['xlsx', 'pdf'])],
        ]);

        return $this->fleetService->exportMonthlyBillingStatement(
            actor: $request->user(),
            company: $fleetCompany,
            periodYm: $validated['period_ym'] ?? now()->format('Y-m'),
            divisionId: isset($validated['fleet_division_id']) ? (int) $validated['fleet_division_id'] : null,
            format: (string) ($validated['format'] ?? 'xlsx'),
        );
    }

    public function vehicleCostReport(Request $request, FleetCompany $fleetCompany): JsonResponse
    {
        $this->authorize('view', $fleetCompany);

        $validated = $request->validate([
            'fleet_division_id' => ['nullable', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'payment_status' => ['nullable', Rule::in(['paid', 'unpaid', 'partial', 'credit_approved'])],
        ]);

        $report = $this->fleetService->buildVehicleCostReport($request->user(), $fleetCompany, $validated);

        return $this->success($report, 'Laporan biaya servis per kendaraan armada berhasil dimuat.');
    }
}
