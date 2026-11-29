<?php

namespace App\Http\Requests\Booking;

use App\Models\Booking;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Booking::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isWalkIn = $this->boolean('is_walk_in');

        return [
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'is_walk_in' => ['nullable', 'boolean'],
            'customer_id' => ['nullable', 'integer', TenantRule::exists('customers', 'id')],
            'vehicle_id' => ['nullable', 'integer', TenantRule::exists('vehicles', 'id')],

            // Field khusus registrasi cepat Walk-in tanpa kendaraan terdaftar sebelumnya
            'walkin_customer_name' => [$isWalkIn ? 'nullable' : 'prohibited', 'string', 'max:180'],
            'walkin_customer_phone' => [$isWalkIn ? 'nullable' : 'prohibited', 'string', 'max:30'],
            'walkin_vehicle_type_id' => [$isWalkIn ? 'nullable' : 'prohibited', 'integer', 'exists:vehicle_types,id'],
            'walkin_plate_number' => [$isWalkIn ? 'nullable' : 'prohibited', 'string', 'max:30'],
            'walkin_brand' => [$isWalkIn ? 'nullable' : 'prohibited', 'string', 'max:80'],
            'walkin_model' => [$isWalkIn ? 'nullable' : 'prohibited', 'string', 'max:100'],
            'walkin_odometer' => [$isWalkIn ? 'nullable' : 'prohibited', 'integer', 'min:0'],

            'booking_date' => ['required', 'date'],
            'booking_time' => ['required', 'string', 'max:10'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', TenantRule::exists('vehicle_services', 'id')],
            'custom_service_name' => ['nullable', 'string', 'max:180'],
            'estimated_duration_minutes' => ['nullable', 'integer', 'min:15', 'max:1440'],
            'complaint' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
