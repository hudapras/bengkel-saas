<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkOrderResource extends JsonResource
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
            'wo_number' => $this->wo_number,
            'booking_id' => $this->booking_id,
            'vehicle_checkin_id' => $this->vehicle_checkin_id,
            'customer_id' => $this->customer_id,
            'vehicle_id' => $this->vehicle_id,
            'odometer' => $this->odometer,
            'complaint' => $this->complaint,
            'advisor_notes' => $this->advisor_notes,
            'status' => $this->status,
            'has_approved_estimate' => (bool) $this->has_approved_estimate,
            'qc_passed' => (bool) $this->qc_passed,
            'entered_at' => $this->entered_at?->toIso8601String(),
            'target_completion_at' => $this->target_completion_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'vehicle' => new VehicleResource($this->whenLoaded('vehicle')),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'uuid' => $item->uuid,
                'item_type' => $item->item_type,
                'item_code_snapshot' => $item->item_code_snapshot,
                'item_name' => $item->item_name,
                'qty' => (float) $item->qty,
                'unit_price' => (float) $item->unit_price,
                'discount_amount' => (float) $item->discount_amount,
                'tax_rate' => (float) $item->tax_rate,
                'tax_amount' => (float) $item->tax_amount,
                'subtotal' => (float) $item->subtotal,
                'work_status' => $item->work_status,
                'is_approved' => (bool) $item->is_approved,
                'is_additional' => (bool) $item->is_additional,
            ])->values()),
            'status_histories' => $this->whenLoaded('statusHistories', fn () => $this->statusHistories->map(fn ($h) => [
                'previous_status' => $h->previous_status,
                'new_status' => $h->new_status,
                'changed_by' => $h->changed_by,
                'changed_at' => $h->changed_at?->toIso8601String(),
                'notes' => $h->notes,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
