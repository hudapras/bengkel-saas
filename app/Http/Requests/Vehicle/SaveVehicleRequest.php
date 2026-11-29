<?php

namespace App\Http\Requests\Vehicle;

use App\Models\Vehicle;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');
        if ($vehicle instanceof Vehicle) {
            return (bool) $this->user()?->can('update', $vehicle);
        }

        return (bool) $this->user()?->can('create', Vehicle::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Vehicle|null $vehicle */
        $vehicle = $this->route('vehicle');

        return [
            'customer_id' => [$vehicle ? 'sometimes' : 'required', 'integer', TenantRule::exists('customers', 'id')],
            'vehicle_type_id' => [$vehicle ? 'sometimes' : 'required', 'integer', 'exists:vehicle_types,id'],
            'external_vehicle_id' => ['nullable', 'string', 'max:100'],
            'plate_number' => [$vehicle ? 'sometimes' : 'required', 'string', 'max:30'],
            'vin' => ['nullable', 'string', 'max:64'],
            'brand' => [$vehicle ? 'sometimes' : 'required', 'string', 'max:80'],
            'model' => [$vehicle ? 'sometimes' : 'required', 'string', 'max:100'],
            'production_year' => ['nullable', 'integer', 'min:1950', 'max:2100'],
            'color' => ['nullable', 'string', 'max:50'],
            'engine_number' => ['nullable', 'string', 'max:64'],
            'transmission' => ['nullable', 'string', 'max:30'],
            'fuel_type' => ['nullable', 'string', 'max:30'],
            'current_odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'mark_odometer_verified' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
