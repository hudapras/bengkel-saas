<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkOrder;

class WorkOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('work_orders.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, WorkOrder $workOrder): bool
    {
        if ((int) $workOrder->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $workOrder->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null && (int) $workOrder->fleet_company_id === (int) $user->fleet_company_id;
        }

        if ($user->isPureMechanic()) {
            if (! $user->canAccessBranch($workOrder->branch_id)) {
                return false;
            }

            return $workOrder->mechanicAssignments()
                ->where('mechanic_id', $user->id)
                ->where('status', '!=', 'cancelled')
                ->exists()
                || $workOrder->items()->where('mechanic_id', $user->id)->exists();
        }

        return $user->hasPermissionTo('work_orders.view') && $user->canAccessBranch($workOrder->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('work_orders.create');
    }

    public function update(User $user, WorkOrder $workOrder): bool
    {
        return (int) $workOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('work_orders.update')
            && $user->canAccessBranch($workOrder->branch_id);
    }

    public function transition(User $user, WorkOrder $workOrder): bool
    {
        return (int) $workOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('work_orders.transition')
            && $user->canAccessBranch($workOrder->branch_id);
    }
}
