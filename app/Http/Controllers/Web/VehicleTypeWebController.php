<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleType\UpdateVehicleTypeSettingRequest;
use App\Models\TenantVehicleType;
use App\Models\VehicleService as VehicleServiceModel;
use App\Services\VehicleTypeSettingService;
use App\Support\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VehicleTypeWebController extends Controller
{
    public function __construct(
        private readonly VehicleTypeSettingService $settingService,
    ) {}

    public function index(Request $request): View
    {
        if (! $request->user()?->hasPermissionTo('vehicle_types.view')) {
            abort(403);
        }

        $configurations = $this->settingService->getTenantConfigurations();
        $serviceCatalog = VehicleServiceModel::query()
            ->with('vehicleType')
            ->orderBy('vehicle_type_id')
            ->orderBy('name')
            ->get();

        return view('vehicle-types.index', compact('configurations', 'serviceCatalog'));
    }

    public function update(UpdateVehicleTypeSettingRequest $request, int $id): RedirectResponse
    {
        $setting = TenantVehicleType::query()->findOrFail($id);
        $data = $request->validated();
        $data['is_enabled'] = $request->boolean('is_enabled');
        if ($request->has('qc_required_present')) {
            $data['qc_required'] = $request->boolean('qc_required');
        }

        $this->settingService->updateSetting($setting, $data);

        return back()->with('status', 'Pengaturan jenis kendaraan berhasil disimpan.');
    }

    public function storeService(Request $request): RedirectResponse
    {
        if (! $request->user()?->hasPermissionTo('vehicle_types.manage')) {
            abort(403);
        }

        $validated = $request->validate([
            'vehicle_type_id' => ['required', 'integer', 'exists:vehicle_types,id'],
            'code' => ['required', 'string', 'max:40', TenantRule::unique('vehicle_services', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'standard_duration_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $this->settingService->saveServiceCatalogItem($validated);

        return back()->with('status', 'Item katalog jasa berhasil ditambahkan.');
    }
}
