<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitBookingPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        if ($this->input('payment_method') === 'cash') {
            return ! $user->isCustomer() && ! $user->isFleetManager()
                && $user->hasPermissionTo('booking_payments.create');
        }

        return $user->hasPermissionTo('booking_payments.create') || $user->isCustomer() || $user->isFleetManager();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $method = (string) $this->input('payment_method', 'manual_transfer');

        return [
            'payment_method' => ['required', Rule::in(['cash', 'manual_transfer', 'payment_gateway'])],
            'amount' => ['required', 'numeric', 'min:1000'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'bank_destination' => ['nullable', 'string', 'max:150'],
            'sender_bank_name' => ['nullable', 'string', 'max:100'],
            'sender_account_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
            'proof_file' => [$method === 'manual_transfer' ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }
}
