<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleCheckinResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'branch_id' => $this->branch_id,
            'checkin_number' => $this->checkin_number,
            'booking_id' => $this->booking_id,
            'customer_id' => $this->customer_id,
            'vehicle_id' => $this->vehicle_id,
            'odometer_value' => $this->odometer_value,
            'odometer_unit' => $this->odometer_unit,
            'fuel_level' => $this->fuel_level,
            'customer_complaint' => $this->customer_complaint,
            'vehicle_condition' => $this->vehicle_condition,
            'advisor_notes' => $this->advisor_notes,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'inspection' => $this->whenLoaded('inspection', fn () => $this->inspection ? [
                'id' => $this->inspection->id,
                'checklist_template_snapshot' => $this->inspection->checklist_template_snapshot,
                'items' => $this->inspection->items->map(fn ($i) => [
                    'id' => $i->id,
                    'item_name' => $i->item_name,
                    'result_status' => $i->result_status,
                    'notes' => $i->notes,
                ])->values(),
            ] : null),
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn ($p) => [
                'id' => $p->id,
                'uuid' => $p->uuid,
                'photo_type' => $p->photo_type,
                'file_uuid' => $p->tenantFile?->uuid,
                'caption' => $p->caption,
            ])->values()),
            'odometer_reading' => $this->whenLoaded('odometerReading', fn () => $this->odometerReading ? [
                'odometer_value' => $this->odometerReading->odometer_value,
                'previous_value' => $this->odometerReading->previous_value,
                'verification_status' => $this->odometerReading->verification_status,
                'sync_status' => $this->odometerReading->sync_status,
            ] : null),
            'work_order' => new WorkOrderResource($this->whenLoaded('workOrder')),
        ];
    }
}
