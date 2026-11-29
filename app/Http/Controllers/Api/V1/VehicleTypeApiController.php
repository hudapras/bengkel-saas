<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\VehicleType\UpdateVehicleTypeSettingRequest;
use App\Http\Resources\TenantVehicleTypeResource;
use App\Models\TenantVehicleType;
use App\Services\VehicleTypeSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VehicleTypeApiController extends ApiController
{
    public function __construct(
        private readonly VehicleTypeSettingService $settingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()?->hasPermissionTo('vehicle_types.view') && ! $request->user()?->hasPermissionTo('vehicles.view')) {
            abort(403, 'Anda tidak memiliki izin mengakses pengaturan jenis kendaraan.');
        }

        $items = $this->settingService->getTenantConfigurations();

        return $this->success(TenantVehicleTypeResource::collection($items), 'Pengaturan jenis kendaraan berhasil dimuat.');
    }

    public function updateSettings(UpdateVehicleTypeSettingRequest $request, int $id): JsonResponse
    {
        $setting = TenantVehicleType::query()
            ->where(fn ($q) => $q->where('id', $id)->orWhere('vehicle_type_id', $id))
            ->firstOrFail();

        $updated = $this->settingService->updateSetting($setting, $request->validated());

        return $this->success(new TenantVehicleTypeResource($updated), 'Pengaturan jenis kendaraan berhasil diperbarui.');
    }
}
