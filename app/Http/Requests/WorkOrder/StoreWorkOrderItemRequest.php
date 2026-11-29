<?php

namespace App\Http\Requests\WorkOrder;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkOrderItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermissionTo('work_orders.update');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'work_order_id' => ['sometimes', 'integer', TenantRule::exists('work_orders', 'id')],
            'item_type' => ['required', Rule::in(['service', 'sparepart'])],
            'source_item_id' => ['nullable', 'integer'],
            'sparepart_id' => ['nullable', 'integer', TenantRule::exists('spareparts', 'id')],
            'item_code_snapshot' => ['nullable', 'string', 'max:60'],
            'item_name' => ['required_without_all:source_item_id,sparepart_id', 'nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:500'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'mechanic_id' => ['nullable', 'integer', TenantRule::exists('users', 'id')],
        ];
    }
}
