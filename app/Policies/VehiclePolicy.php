<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;

class VehiclePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('vehicles.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        if ((int) $vehicle->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $vehicle->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null && (int) $vehicle->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('vehicles.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('vehicles.create');
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return (int) $vehicle->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('vehicles.update');
    }
}
