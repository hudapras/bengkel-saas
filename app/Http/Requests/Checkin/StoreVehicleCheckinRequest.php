<?php

namespace App\Http\Requests\Checkin;

use App\Models\VehicleCheckin;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVehicleCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', VehicleCheckin::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $hasBooking = $this->filled('booking_id');

        return [
            'booking_id' => ['nullable', 'integer', TenantRule::exists('bookings', 'id')],
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'customer_id' => [$hasBooking ? 'nullable' : 'required', 'integer', TenantRule::exists('customers', 'id')],
            'vehicle_id' => [$hasBooking ? 'nullable' : 'required', 'integer', TenantRule::exists('vehicles', 'id')],
            'odometer_value' => ['required', 'integer', 'min:0', 'max:9999999'],
            'odometer_unit' => ['nullable', Rule::in(['km', 'mi'])],
            'fuel_level' => ['nullable', 'string', 'max:30'],
            'customer_complaint' => [$hasBooking ? 'nullable' : 'required', 'string', 'max:2000'],
            'vehicle_condition' => ['nullable', 'string', 'max:2000'],
            'advisor_notes' => ['nullable', 'string', 'max:2000'],
            'target_completion_at' => ['nullable', 'date'],
            'inspection_notes' => ['nullable', 'string', 'max:1000'],
            'checklist_items' => ['nullable', 'array'],
            'checklist_items.*.item_name' => ['required_with:checklist_items', 'string', 'max:200'],
            'checklist_items.*.result_status' => ['required_with:checklist_items', Rule::in(['good', 'attention', 'damaged', 'not_applicable'])],
            'checklist_items.*.notes' => ['nullable', 'string', 'max:500'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photo_captions' => ['nullable', 'array'],
            'photo_captions.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
