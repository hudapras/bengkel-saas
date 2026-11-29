<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'customer_id' => $this->customer_id,
            'fleet_company_id' => $this->fleet_company_id,
            'fleet_division_id' => $this->fleet_division_id,
            'fleet_division' => $this->whenLoaded('fleetDivision', fn () => $this->fleetDivision ? [
                'id' => $this->fleetDivision->id,
                'code' => $this->fleetDivision->code,
                'name' => $this->fleetDivision->name,
            ] : null),
            'external_vehicle_id' => $this->external_vehicle_id,
            'vehicle_type_id' => $this->vehicle_type_id,
            'vehicle_type' => $this->whenLoaded('vehicleType', fn () => [
                'id' => $this->vehicleType->id,
                'code' => $this->vehicleType->code,
                'name' => $this->vehicleType->name,
            ]),
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'uuid' => $this->customer->uuid,
                'customer_code' => $this->customer->customer_code,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'plate_number' => $this->plate_number,
            'vin' => $this->vin,
            'brand' => $this->brand,
            'model' => $this->model,
            'production_year' => $this->production_year,
            'color' => $this->color,
            'engine_number' => $this->engine_number,
            'transmission' => $this->transmission,
            'fuel_type' => $this->fuel_type,
            'current_odometer' => $this->current_odometer,
            'previous_odometer' => $this->previous_odometer,
            'odometer_needs_verification' => (bool) $this->odometer_needs_verification,
            'odometer_verification_note' => $this->odometer_verification_note,
            'notes' => $this->notes,
            'integration_status' => $this->integration_status,
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
