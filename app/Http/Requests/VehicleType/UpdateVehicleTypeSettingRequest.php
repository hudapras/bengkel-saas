<?php

namespace App\Http\Requests\VehicleType;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVehicleTypeSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermissionTo('vehicle_types.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_enabled' => ['nullable', 'boolean'],
            'custom_label' => ['nullable', 'string', 'max:100'],
            'service_interval_km' => ['required', 'integer', 'min:500', 'max:200000'],
            'service_interval_months' => ['required', 'integer', 'min:1', 'max:60'],
            'checklist_items_text' => ['nullable', 'string', 'max:5000'],
            'checklist_config' => ['nullable', 'array'],
            'checklist_config.*' => ['string', 'max:200'],
            'qc_required' => ['nullable', 'boolean'],
            'qc_checklist_items_text' => ['nullable', 'string', 'max:5000'],
            'qc_checklist_config' => ['nullable', 'array'],
            'qc_checklist_config.*' => ['string', 'max:200'],
        ];
    }
}
