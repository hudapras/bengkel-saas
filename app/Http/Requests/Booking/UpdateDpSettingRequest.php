<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDpSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermissionTo('dp_settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dp_mode' => ['required', Rule::in(['none', 'optional', 'mandatory'])],
            'calculation_type' => ['required', Rule::in(['fixed', 'percentage'])],
            'fixed_amount' => ['required', 'numeric', 'min:0'],
            'percentage_value' => ['required', 'numeric', 'min:0', 'max:100'],
            'payment_deadline_minutes' => ['required', 'integer', 'min:10', 'max:10080'],
            'refundable_before_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'refund_policy_notes' => ['nullable', 'string', 'max:2000'],
            'bank_accounts' => ['nullable', 'array'],
            'bank_accounts.*.bank_name' => ['nullable', 'string', 'max:80'],
            'bank_accounts.*.account_number' => ['nullable', 'string', 'max:60'],
            'bank_accounts.*.account_holder' => ['nullable', 'string', 'max:150'],
        ];
    }
}
