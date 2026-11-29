<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantVehicleTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'vehicle_type_id' => $this->vehicle_type_id,
            'code' => $this->vehicleType?->code,
            'name' => $this->custom_label ?: $this->vehicleType?->name,
            'system_name' => $this->vehicleType?->name,
            'is_enabled' => (bool) $this->is_enabled,
            'service_interval_km' => $this->service_interval_km,
            'service_interval_months' => $this->service_interval_months,
            'checklist_config' => $this->checklist_config ?? [],
            'qc_required' => (bool) ($this->qc_required ?? true),
            'qc_checklist_config' => $this->qc_checklist_config ?? [],
        ];
    }
}
