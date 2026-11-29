<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('customers.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, Customer $customer): bool
    {
        if ((int) $customer->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return (int) $user->customer_id === (int) $customer->id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null
                && (int) $customer->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('customers.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('customers.create');
    }

    public function update(User $user, Customer $customer): bool
    {
        return (int) $customer->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('customers.update');
    }
}
