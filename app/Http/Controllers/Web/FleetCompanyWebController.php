<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FleetCompany;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Fleet\FleetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FleetCompanyWebController extends Controller
{
    public function __construct(
        private readonly FleetService $fleetService,
    ) {}

    public function index(Request $request): View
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

        $companies = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('fleet.index', compact('companies'));
    }

    public function store(Request $request): RedirectResponse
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
        ]);

        $company = $this->fleetService->createCompany($validated);

        return redirect()->route('fleet-companies.show', $company)->with('status', "Perusahaan armada {$company->name} berhasil ditambahkan.");
    }

    public function show(Request $request, FleetCompany $fleetCompany): View
    {
        $this->authorize('view', $fleetCompany);
        $user = $request->user();

        $requestedDivisionId = $request->filled('fleet_division_id') ? (int) $request->query('fleet_division_id') : null;
        $effectiveDivisionId = $this->fleetService->assertAuthorizedForFleetDivision($user, $fleetCompany, $requestedDivisionId);
        $periodYm = (string) $request->query('period_ym', now()->format('Y-m'));

        $fleetCompany->load([
            'divisions',
            'approvalTiers.approver',
            'vehicles' => fn ($vq) => $effectiveDivisionId !== null ? $vq->where('fleet_division_id', $effectiveDivisionId) : $vq,
            'vehicles.vehicleType',
            'vehicles.fleetDivision',
            'fleetUsers.user',
            'fleetUsers.division',
            'placementHistories' => fn ($hq) => $hq->with(['vehicle', 'fromDivision', 'toDivision', 'changer'])->limit(25),
        ]);

        $summary = $this->fleetService->buildConsolidatedSummary($fleetCompany, $effectiveDivisionId);
        $monthlyStatement = $this->fleetService->buildMonthlyBillingStatement($user, $fleetCompany, $periodYm, $effectiveDivisionId);
        $vehicleCostReport = $this->fleetService->buildVehicleCostReport($user, $fleetCompany, [
            'fleet_division_id' => $effectiveDivisionId,
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'payment_status' => $request->query('payment_status'),
        ]);

        $fleetUsersPool = User::query()
            ->forCurrentTenant()
            ->where('status', 'active')
            ->whereHas('roles', fn ($rq) => $rq->where('slug', 'fleet_manager'))
            ->orderBy('name')
            ->get();

        $linkableVehicles = Vehicle::query()
            ->where(function ($vq) use ($fleetCompany): void {
                $vq->whereNull('fleet_company_id')
                    ->orWhere('fleet_company_id', $fleetCompany->id);
            })
            ->orderBy('plate_number')
            ->limit(150)
            ->get();

        return view('fleet.show', compact(
            'fleetCompany',
            'summary',
            'monthlyStatement',
            'vehicleCostReport',
            'fleetUsersPool',
            'linkableVehicles',
            'effectiveDivisionId',
            'periodYm',
        ));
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

    public function update(Request $request, FleetCompany $fleetCompany): RedirectResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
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

        $this->fleetService->updateCompany($fleetCompany, $validated);

        return back()->with('status', 'Pengaturan batas persetujuan & kredit armada berhasil diperbarui.');
    }

    public function storeDivision(Request $request, FleetCompany $fleetCompany): RedirectResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $division = $this->fleetService->upsertDivision($fleetCompany, $validated);

        return back()->with('status', "Divisi armada '{$division->name}' berhasil disimpan.");
    }

    public function storeApprovalTier(Request $request, FleetCompany $fleetCompany): RedirectResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'tier_level' => ['required', 'integer', 'min:1', 'max:5'],
            'tier_name' => ['required', 'string', 'max:120'],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'approver_user_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tier = $this->fleetService->upsertApprovalTier($fleetCompany, $validated);

        return back()->with('status', "Level Persetujuan Tahap {$tier->tier_level} ({$tier->tier_name}) berhasil disimpan.");
    }

    public function upsertPic(Request $request, FleetCompany $fleetCompany): RedirectResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'fleet_division_id' => ['nullable', 'integer'],
            'fleet_role' => ['required', Rule::in(['pic_approver', 'viewer', 'driver'])],
            'approval_limit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->fleetService->upsertFleetUser($fleetCompany, $validated);

        return back()->with('status', 'Hak akses PIC / Pengguna Armada berhasil disimpan.');
    }

    public function attachVehicle(Request $request, FleetCompany $fleetCompany): RedirectResponse
    {
        $this->authorize('update', $fleetCompany);

        $validated = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'fleet_division_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $vehicle = Vehicle::query()->findOrFail((int) $validated['vehicle_id']);
        $this->fleetService->assignVehicle(
            company: $fleetCompany,
            vehicle: $vehicle,
            divisionId: ! empty($validated['fleet_division_id']) ? (int) $validated['fleet_division_id'] : null,
            notes: $validated['notes'] ?? null,
        );

        return back()->with('status', "Penempatan kendaraan {$vehicle->plate_number} pada armada {$fleetCompany->name} berhasil dicatat.");
    }
}
