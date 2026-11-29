<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'booking_id' => $this->booking_id,
            'payment_number' => $this->payment_number,
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,
            'amount' => (float) $this->amount,
            'allocated_amount' => (float) $this->allocated_amount,
            'status' => $this->status,
            'bank_destination' => $this->bank_destination,
            'sender_bank_name' => $this->sender_bank_name,
            'sender_account_name' => $this->sender_account_name,
            'proof_file_uuid' => $this->whenLoaded('proofFile', fn () => $this->proofFile?->uuid),
            'verified_by' => $this->verified_by,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verification_notes' => $this->verification_notes,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
