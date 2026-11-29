<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $branch = $this->route('branch');

        if ($branch instanceof Branch) {
            return (bool) $this->user()?->can('update', $branch);
        }

        return (bool) $this->user()?->can('create', Branch::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Branch|null $branch */
        $branch = $this->route('branch');
        $uniqueRule = TenantRule::unique('branches', 'branch_code');
        if ($branch) {
            $uniqueRule = $uniqueRule->ignore($branch->id);
        }

        return [
            'branch_code' => [$branch ? 'sometimes' : 'required', 'string', 'max:30', $uniqueRule],
            'name' => [$branch ? 'sometimes' : 'required', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'is_default' => ['nullable', 'boolean'],
            'slot_capacity_per_hour' => ['nullable', 'integer', 'min:1', 'max:50'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
