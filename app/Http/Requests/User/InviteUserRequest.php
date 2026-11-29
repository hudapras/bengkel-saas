<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['required', 'integer', TenantRule::exists('roles', 'id')],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['integer', TenantRule::exists('branches', 'id')],
        ];
    }
}
