<?php

namespace App\Policies;

use App\Models\FleetCompany;
use App\Models\User;

class FleetCompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('fleet.view') || $user->isFleetManager();
    }

    public function view(User $user, FleetCompany $fleetCompany): bool
    {
        if ((int) $fleetCompany->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isFleetManager()) {
            if ((int) $user->fleet_company_id === (int) $fleetCompany->id) {
                return true;
            }

            return $fleetCompany->fleetUsers()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->exists();
        }

        return $user->hasPermissionTo('fleet.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('fleet.manage');
    }

    public function update(User $user, FleetCompany $fleetCompany): bool
    {
        return (int) $fleetCompany->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('fleet.manage');
    }
}
