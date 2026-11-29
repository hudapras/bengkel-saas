<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VehicleCheckin;

class VehicleCheckinPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('checkins.view');
    }

    public function view(User $user, VehicleCheckin $checkin): bool
    {
        return (int) $checkin->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('checkins.view')
            && $user->canAccessBranch($checkin->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('checkins.create');
    }
}
