<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status,
            'default_branch_id' => $this->default_branch_id,
            'customer_id' => $this->customer_id,
            'fleet_company_id' => $this->fleet_company_id,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(fn ($r) => [
                'id' => $r->id,
                'slug' => $r->slug,
                'name' => $r->name,
            ])->values()),
            'branches' => $this->whenLoaded('branches', fn () => $this->branches->map(fn ($b) => [
                'id' => $b->id,
                'uuid' => $b->uuid,
                'branch_code' => $b->branch_code,
                'name' => $b->name,
            ])->values()),
            'permissions' => array_keys($this->permissionMap()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
