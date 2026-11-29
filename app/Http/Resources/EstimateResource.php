<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EstimateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isInternalStaff = $user && ! $user->isCustomer() && ! $user->isFleetManager();

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'estimate_number' => $this->estimate_number,
            'work_order_id' => $this->work_order_id,
            'customer_id' => $this->customer_id,
            'fleet_company_id' => $this->fleet_company_id,
            'vehicle_id' => $this->vehicle_id,
            'status' => $this->status,
            'status_label' => $this->statusEnum()->label(),
            'current_version_number' => $this->current_version_number,
            'current_version_id' => $this->current_version_id,
            'approved_version_id' => $this->approved_version_id,
            'versions' => $this->whenLoaded('versions', fn () => $this->versions->map(fn ($ver) => [
                'id' => $ver->id,
                'uuid' => $ver->uuid,
                'version_number' => $ver->version_number,
                'version_code' => $ver->version_code,
                'status' => $ver->status,
                'subtotal_services' => (float) $ver->subtotal_services,
                'subtotal_parts' => (float) $ver->subtotal_parts,
                'additional_fees' => (float) $ver->additional_fees,
                'discount_amount' => (float) $ver->discount_amount,
                'tax_rate' => (float) $ver->tax_rate,
                'tax_amount' => (float) $ver->tax_amount,
                'grand_total' => (float) $ver->grand_total,
                'previous_approved_total' => (float) $ver->previous_approved_total,
                'requires_new_approval' => (bool) $ver->requires_new_approval,
                'revision_reason' => $ver->revision_reason,
                'customer_notes' => $ver->customer_notes,
                'internal_notes' => $isInternalStaff ? $ver->internal_notes : null,
                'valid_until' => $ver->valid_until?->toIso8601String(),
                'sent_at' => $ver->sent_at?->toIso8601String(),
                'decided_at' => $ver->decided_at?->toIso8601String(),
                'tier_approvals' => $ver->relationLoaded('tierApprovals') ? $ver->tierApprovals->map(fn ($ta) => [
                    'id' => $ta->id,
                    'tier_level' => $ta->tier_level,
                    'tier_name' => $ta->tier_name_snapshot,
                    'approver_name' => $ta->approver_name,
                    'decision' => $ta->decision,
                    'amount_snapshot' => (float) $ta->amount_snapshot,
                    'notes' => $ta->notes,
                    'decided_at' => $ta->decided_at?->toIso8601String(),
                ])->values() : [],
                'items' => $ver->relationLoaded('items') ? $ver->items->map(fn ($it) => [
                    'id' => $it->id,
                    'work_order_item_id' => $it->work_order_item_id,
                    'item_type' => $it->item_type,
                    'item_code_snapshot' => $it->item_code_snapshot,
                    'item_name' => $it->item_name,
                    'description' => $it->description,
                    'qty' => (float) $it->qty,
                    'unit_price' => (float) $it->unit_price,
                    'discount_amount' => (float) $it->discount_amount,
                    'tax_rate' => (float) $it->tax_rate,
                    'tax_amount' => (float) $it->tax_amount,
                    'subtotal' => (float) $it->subtotal,
                    'is_additional' => (bool) $it->is_additional,
                    'approval_status' => $it->approval_status,
                ])->values() : [],
            ])->values()),
            'approvals' => $this->whenLoaded('approvals', fn () => $this->approvals->map(fn ($ap) => [
                'id' => $ap->id,
                'uuid' => $ap->uuid,
                'estimate_version_id' => $ap->estimate_version_id,
                'decision' => $ap->decision,
                'channel' => $ap->channel,
                'confirmation_media' => $ap->confirmation_media,
                'approver_name' => $ap->approver_name,
                'approver_role_label' => $ap->approver_role_label,
                'total_amount_snapshot' => (float) $ap->total_amount_snapshot,
                'notes' => $ap->notes,
                'decided_at' => $ap->decided_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
