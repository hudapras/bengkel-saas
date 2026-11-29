<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Vehicle\SaveVehicleRequest;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Services\TenantStorageService;
use App\Services\VehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VehicleApiController extends ApiController
{
    public function __construct(
        private readonly VehicleService $vehicleService,
        private readonly TenantStorageService $storageService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);

        $user = $request->user();
        $query = Vehicle::query()->with(['customer', 'vehicleType', 'fleetDivision']);

        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where(function ($fq) use ($user): void {
                $fq->where('fleet_company_id', $user->fleet_company_id ?? 0)
                    ->orWhereIn('fleet_company_id', \App\Models\FleetUser::withoutGlobalScopes()
                        ->where('user_id', $user->id)
                        ->where('is_active', true)
                        ->pluck('fleet_company_id'));
            });
        }

        if ($fleetDivisionId = $request->query('fleet_division_id')) {
            $query->where('fleet_division_id', (int) $fleetDivisionId);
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

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(VehicleResource::collection($paginator), $paginator, 'Daftar kendaraan berhasil dimuat.');
    }

    public function store(SaveVehicleRequest $request): JsonResponse
    {
        $vehicle = $this->vehicleService->createVehicle($request->validated());

        return $this->success(new VehicleResource($vehicle), 'Kendaraan berhasil ditambahkan.', 201);
    }

    public function show(Vehicle $vehicle): JsonResponse
    {
        $this->authorize('view', $vehicle);

        return $this->success(new VehicleResource($vehicle->load(['customer', 'vehicleType'])), 'Detail kendaraan berhasil dimuat.');
    }

    public function update(SaveVehicleRequest $request, Vehicle $vehicle): JsonResponse
    {
        $updated = $this->vehicleService->updateVehicle($vehicle, $request->validated());

        return $this->success(new VehicleResource($updated), 'Data kendaraan berhasil diperbarui.');
    }

    public function export(Request $request): StreamedResponse
    {
        if (! $request->user()?->hasPermissionTo('vehicles.view') && ! $request->user()?->hasPermissionTo('reports.view')) {
            abort(403, 'Anda tidak memiliki izin mengekspor data kendaraan.');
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
            'kendaraan',
            ['Plat Nomor', 'VIN', 'Jenis', 'Merek', 'Model', 'Tahun', 'Odometer', 'Pemilik', 'Status Integrasi'],
            $rows
        );
    }
}
