<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'code' => $this->code,
            'name' => $this->name,
            'slug' => $this->slug,
            'business_name' => $this->business_name,
            'owner_name' => $this->owner_name,
            'npwp' => $this->npwp,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp_number' => $this->whatsapp_number,
            'address' => $this->address,
            'currency' => $this->currency,
            'tax_percentage' => (float) $this->tax_percentage,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'vehicle_integration_enabled' => (bool) $this->vehicle_integration_enabled,
            'trial_started_at' => $this->trial_started_at?->toIso8601String(),
            'trial_ends_at' => $this->trial_ends_at?->toIso8601String(),
            'subscription' => $this->whenLoaded('currentSubscription', fn () => $this->currentSubscription ? [
                'status' => $this->currentSubscription->status,
                'plan_name' => $this->currentSubscription->plan?->name,
                'max_branches' => $this->currentSubscription->max_branches_snapshot,
                'ends_at' => $this->currentSubscription->ends_at?->toIso8601String(),
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
