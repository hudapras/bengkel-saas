<?php

namespace App\Services;

use App\Models\TenantVehicleType;
use App\Models\VehicleService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;

class VehicleTypeSettingService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantProvisioningService $provisioningService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, TenantVehicleType>
     */
    public function getTenantConfigurations(): Collection
    {
        $tenant = $this->tenantContext->tenant();
        if ($tenant && TenantVehicleType::query()->count() === 0) {
            $this->provisioningService->provisionVehicleTypesForTenant($tenant);
        }

        return TenantVehicleType::query()
            ->with('vehicleType')
            ->orderBy('vehicle_type_id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSetting(TenantVehicleType $setting, array $data): TenantVehicleType
    {
        $oldValues = $setting->only([
            'is_enabled',
            'custom_label',
            'service_interval_km',
            'service_interval_months',
            'checklist_config',
            'qc_required',
            'qc_checklist_config',
        ]);

        $checklist = $setting->checklist_config;
        if (array_key_exists('checklist_items_text', $data)) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $data['checklist_items_text']) ?: [];
            $checklist = array_values(array_filter(array_map('trim', $lines), fn ($line) => $line !== ''));
        } elseif (array_key_exists('checklist_config', $data) && is_array($data['checklist_config'])) {
            $checklist = array_values(array_filter(array_map('trim', $data['checklist_config']), fn ($line) => $line !== ''));
        }

        $qcChecklist = $setting->qc_checklist_config;
        if (array_key_exists('qc_checklist_items_text', $data)) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $data['qc_checklist_items_text']) ?: [];
            $qcChecklist = array_values(array_filter(array_map('trim', $lines), fn ($line) => $line !== ''));
        } elseif (array_key_exists('qc_checklist_config', $data) && is_array($data['qc_checklist_config'])) {
            $qcChecklist = array_values(array_filter(array_map('trim', $data['qc_checklist_config']), fn ($line) => $line !== ''));
        }

        $setting->update([
            'is_enabled' => array_key_exists('is_enabled', $data) ? (bool) $data['is_enabled'] : $setting->is_enabled,
            'custom_label' => array_key_exists('custom_label', $data) ? $data['custom_label'] : $setting->custom_label,
            'service_interval_km' => isset($data['service_interval_km']) ? (int) $data['service_interval_km'] : $setting->service_interval_km,
            'service_interval_months' => isset($data['service_interval_months']) ? (int) $data['service_interval_months'] : $setting->service_interval_months,
            'checklist_config' => $checklist,
            'qc_required' => array_key_exists('qc_required', $data) ? (bool) $data['qc_required'] : ($setting->qc_required ?? true),
            'qc_checklist_config' => $qcChecklist,
        ]);

        $this->auditLogger->log(
            action: 'vehicle_type.settings_updated',
            module: 'vehicle_types',
            entity: $setting,
            oldValues: $oldValues,
            newValues: $setting->only([
                'is_enabled',
                'custom_label',
                'service_interval_km',
                'service_interval_months',
                'checklist_config',
                'qc_required',
                'qc_checklist_config',
            ]),
        );

        return $setting->load('vehicleType');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveServiceCatalogItem(array $data, ?VehicleService $service = null): VehicleService
    {
        $payload = [
            'vehicle_type_id' => (int) $data['vehicle_type_id'],
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => $data['name'],
            'category' => $data['category'] ?? 'Servis Umum',
            'standard_duration_minutes' => (int) ($data['standard_duration_minutes'] ?? 60),
            'base_price' => (float) ($data['base_price'] ?? 0),
            'is_taxable' => (bool) ($data['is_taxable'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'description' => $data['description'] ?? null,
        ];

        if ($service) {
            $old = $service->only(['code', 'name', 'base_price', 'is_active']);
            $service->update($payload);
            $this->auditLogger->log('vehicle_service.updated', 'vehicle_types', $service, oldValues: $old, newValues: $payload);

            return $service->refresh();
        }

        $created = VehicleService::query()->create($payload);
        $this->auditLogger->log('vehicle_service.created', 'vehicle_types', $created, newValues: $payload);

        return $created;
    }
}
