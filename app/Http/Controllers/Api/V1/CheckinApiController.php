<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Checkin\StoreVehicleCheckinRequest;
use App\Http\Resources\VehicleCheckinResource;
use App\Models\VehicleCheckin;
use App\Services\Checkin\VehicleCheckinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckinApiController extends ApiController
{
    public function __construct(
        private readonly VehicleCheckinService $checkinService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', VehicleCheckin::class);

        $paginator = VehicleCheckin::query()
            ->with(['customer', 'vehicle', 'workOrder'])
            ->latest('id')
            ->paginate((int) $request->query('per_page', 15));

        return $this->paginated(VehicleCheckinResource::collection($paginator), $paginator, 'Daftar check-in kendaraan berhasil dimuat.');
    }

    public function store(StoreVehicleCheckinRequest $request): JsonResponse
    {
        $photos = $request->file('photos', []);
        $result = $this->checkinService->processCheckin($request->validated(), is_array($photos) ? $photos : []);

        $checkin = $result['checkin']->load(['inspection.items', 'photos.tenantFile', 'odometerReading', 'workOrder']);

        return $this->success(new VehicleCheckinResource($checkin), 'Check-in kendaraan & pembuatan Work Order berhasil.', 201);
    }

    public function show(VehicleCheckin $checkin): JsonResponse
    {
        $this->authorize('view', $checkin);

        $checkin->load(['inspection.items', 'photos.tenantFile', 'odometerReading', 'workOrder']);

        return $this->success(new VehicleCheckinResource($checkin), 'Detail check-in berhasil dimuat.');
    }
}
