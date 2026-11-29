<?php

namespace App\Http\Requests\Customer;

use App\Models\Customer;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');
        if ($customer instanceof Customer) {
            return (bool) $this->user()?->can('update', $customer);
        }

        return (bool) $this->user()?->can('create', Customer::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Customer|null $customer */
        $customer = $this->route('customer');
        $codeUnique = TenantRule::unique('customers', 'customer_code');
        if ($customer) {
            $codeUnique = $codeUnique->ignore($customer->id);
        }

        return [
            'customer_code' => ['nullable', 'string', 'max:40', $codeUnique],
            'customer_type' => [$customer ? 'sometimes' : 'required', Rule::in(['individual', 'company'])],
            'name' => [$customer ? 'sometimes' : 'required', 'string', 'max:180'],
            'phone' => [$customer ? 'sometimes' : 'required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
