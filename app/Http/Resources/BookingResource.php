<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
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
            'booking_number' => $this->booking_number,
            'booking_source' => $this->booking_source,
            'is_walk_in' => (bool) $this->is_walk_in,
            'customer_id' => $this->customer_id,
            'vehicle_id' => $this->vehicle_id,
            'booking_date' => $this->booking_date?->toDateString(),
            'booking_time' => substr((string) $this->booking_time, 0, 5),
            'estimated_duration_minutes' => $this->estimated_duration_minutes,
            'estimated_total' => (float) $this->estimated_total,
            'complaint' => $this->complaint,
            'notes' => $this->notes,
            'status' => $this->status,
            'dp_mode_snapshot' => $this->dp_mode_snapshot,
            'dp_required_amount' => (float) $this->dp_required_amount,
            'dp_paid_amount' => (float) $this->dp_paid_amount,
            'dp_status' => $this->dp_status,
            'dp_hold_expires_at' => $this->dp_hold_expires_at?->toIso8601String(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'vehicle' => new VehicleResource($this->whenLoaded('vehicle')),
            'services' => $this->whenLoaded('services', fn () => $this->services->map(fn ($s) => [
                'id' => $s->id,
                'service_code_snapshot' => $s->service_code_snapshot,
                'service_name' => $s->service_name,
                'estimated_duration_minutes' => $s->estimated_duration_minutes,
                'unit_price_snapshot' => (float) $s->unit_price_snapshot,
                'subtotal_snapshot' => (float) $s->subtotal_snapshot,
            ])->values()),
            'payments' => BookingPaymentResource::collection($this->whenLoaded('payments')),
            'work_order_id' => $this->whenLoaded('workOrder', fn () => $this->workOrder?->id),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
