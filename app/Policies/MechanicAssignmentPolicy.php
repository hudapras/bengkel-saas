<?php

namespace App\Policies;

use App\Models\MechanicAssignment;
use App\Models\User;
use App\Models\WorkOrder;

class MechanicAssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('mechanic_tasks.view');
    }

    public function view(User $user, MechanicAssignment $assignment): bool
    {
        if ((int) $assignment->tenant_id !== (int) $user->tenant_id || ! $user->canAccessBranch($assignment->branch_id)) {
            return false;
        }

        if ($user->isPureMechanic()) {
            return (int) $assignment->mechanic_id === (int) $user->id;
        }

        return $user->hasPermissionTo('mechanic_tasks.view');
    }

    public function assign(User $user, WorkOrder $workOrder): bool
    {
        return (int) $workOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('mechanics.assign')
            && $user->canAccessBranch($workOrder->branch_id);
    }

    public function execute(User $user, MechanicAssignment $assignment): bool
    {
        if ((int) $assignment->tenant_id !== (int) $user->tenant_id || ! $user->canAccessBranch($assignment->branch_id)) {
            return false;
        }

        if (! $user->hasPermissionTo('mechanic_tasks.execute')) {
            return false;
        }

        if ($user->isPureMechanic()) {
            return (int) $assignment->mechanic_id === (int) $user->id;
        }

        return true;
    }
}
