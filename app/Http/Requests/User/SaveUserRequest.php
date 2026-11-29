<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');
        if ($target instanceof User) {
            return (bool) $this->user()?->can('update', $target);
        }

        return (bool) $this->user()?->can('create', User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->route('user');

        return [
            'name' => [$target ? 'sometimes' : 'required', 'string', 'max:150'],
            'email' => [
                $target ? 'sometimes' : 'required',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($target?->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => [$target ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
            'role_id' => [$target ? 'sometimes' : 'required', 'integer', TenantRule::exists('roles', 'id')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', TenantRule::exists('branches', 'id')],
            'default_branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'suspended'])],
        ];
    }
}
