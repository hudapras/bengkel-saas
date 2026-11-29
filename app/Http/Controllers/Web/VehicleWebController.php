<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicle\SaveVehicleRequest;
use App\Models\Customer;
use App\Models\IntegrationEvent;
use App\Models\ServiceReminder;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\Reminder\ServiceReminderService;
use App\Services\TenantStorageService;
use App\Services\VehicleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VehicleWebController extends Controller
{
    public function __construct(
        private readonly VehicleService $vehicleService,
        private readonly VehicleIntegrationService $integrationService,
        private readonly TenantStorageService $storageService,
        private readonly ServiceReminderService $reminderService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Vehicle::class);
        $user = $request->user();

        $query = Vehicle::query()->with(['customer', 'vehicleType']);
        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where('fleet_company_id', $user->fleet_company_id ?? 0);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('plate_number', 'like', "%{$search}%")
                    ->orWhere('vin', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        if ($vehicleTypeId = $request->query('vehicle_type_id')) {
            $query->where('vehicle_type_id', (int) $vehicleTypeId);
        }

        $vehicles = $query->latest('id')->paginate(15)->withQueryString();
        $customers = $user->hasPermissionTo('customers.view')
            ? Customer::query()->where('status', 'active')->orderBy('name')->limit(200)->get()
            : collect();
        $enabledTypes = TenantVehicleType::query()->with('vehicleType')->where('is_enabled', true)->get();

        $externalMatches = null;
        if ($extQuery = trim((string) $request->query('external_q', ''))) {
            if ($user->hasPermissionTo('integrations.view')) {
                $externalMatches = $this->integrationService->searchExternalVehicles($extQuery)['results'];
            }
        }

        return view('vehicles.index', compact('vehicles', 'customers', 'enabledTypes', 'externalMatches'));
    }

    public function store(SaveVehicleRequest $request): RedirectResponse
    {
        $vehicle = $this->vehicleService->createVehicle($request->validated());

        return redirect()->route('vehicles.show', $vehicle)->with('status', "Kendaraan '{$vehicle->plate_number}' berhasil ditambahkan.");
    }

    public function show(Vehicle $vehicle): View
    {
        $this->authorize('view', $vehicle);
        $vehicle->load([
            'customer',
            'vehicleType',
            'ownershipHistories.previousCustomer',
            'ownershipHistories.newCustomer',
            'ownershipHistories.changer',
            'serviceReminders.sourceWorkOrder',
        ]);

        $customers = request()->user()?->hasPermissionTo('customers.view')
            ? Customer::query()->where('status', 'active')->orderBy('name')->limit(200)->get()
            : collect();

        $allTenantTypes = TenantVehicleType::query()->with('vehicleType')->get();

        $integrationEvents = IntegrationEvent::query()
            ->where('entity_type', Vehicle::class)
            ->where('entity_id', $vehicle->id)
            ->latest('id')
            ->take(10)
            ->get();

        return view('vehicles.show', compact('vehicle', 'customers', 'allTenantTypes', 'integrationEvents'));
    }

    public function update(SaveVehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $updated = $this->vehicleService->updateVehicle($vehicle, $request->validated());

        $msg = $updated->odometer_needs_verification
            ? 'Data kendaraan disimpan dengan penanda verifikasi odometer karena nilai odometer lebih rendah dari sebelumnya.'
            : 'Data kendaraan berhasil diperbarui.';

        return back()->with('status', $msg);
    }

    public function syncRegister(Request $request, Vehicle $vehicle): RedirectResponse
    {
        if (! $request->user()?->hasPermissionTo('integrations.manage')) {
            abort(403);
        }

        $event = $this->integrationService->requestVehicleRegistration($vehicle);

        return back()->with('status', "Sinkronisasi registrasi kendaraan selesai (Status: {$event->status}).");
    }

    public function syncOdometer(Request $request, Vehicle $vehicle): RedirectResponse
    {
        if (! $request->user()?->hasPermissionTo('integrations.manage')) {
            abort(403);
        }

        $event = $this->integrationService->requestOdometerUpdate($vehicle, $vehicle->current_odometer);

        return back()->with('status', "Permintaan sinkronisasi odometer dikirim (Status: {$event->status}).");
    }

    public function storeReminder(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);

        $validated = $request->validate([
            'scheduled_date' => ['required', 'date'],
            'target_odometer' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $rem = $this->reminderService->createManualReminder($vehicle, $validated);

        return back()->with('status', "Pengingat servis {$rem->reminder_number} berhasil dijadwalkan.");
    }

    public function cancelReminder(Request $request, ServiceReminder $reminder): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo('vehicles.update') || $request->user()->hasPermissionTo('notifications.manage'), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->reminderService->cancelReminder($reminder, $validated['reason']);

        return back()->with('status', 'Pengingat servis berhasil dibatalkan.');
    }

    public function export(Request $request): StreamedResponse
    {
        if (! $request->user()?->hasPermissionTo('vehicles.view') && ! $request->user()?->hasPermissionTo('reports.view')) {
            abort(403);
        }

        $vehicles = Vehicle::query()->with(['customer', 'vehicleType'])->orderBy('plate_number')->get();
        $rows = $vehicles->map(fn (Vehicle $v) => [
            $v->plate_number,
            $v->vin,
            $v->vehicleType?->name,
            $v->brand,
            $v->model,
            $v->production_year,
            $v->current_odometer,
            $v->customer?->name,
            $v->integration_status,
        ]);

        return $this->storageService->streamCsvExport(
            'vehicles',
            'data-kendaraan',
            ['Plat Nomor', 'VIN', 'Jenis', 'Merek', 'Model', 'Tahun', 'Odometer (km)', 'Pemilik', 'Status Integrasi'],
            $rows
        );
    }
}
