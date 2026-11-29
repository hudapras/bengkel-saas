<?php

namespace App\Policies;

use App\Models\Estimate;
use App\Models\FleetUser;
use App\Models\User;
use App\Models\WorkOrder;

class EstimatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('estimates.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, Estimate $estimate): bool
    {
        if ((int) $estimate->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            // Jika kendaraan terikat pada armada perusahaan, pelanggan/pengemudi biasa tidak menjadi penentu keuangan armada
            if ($estimate->fleet_company_id !== null) {
                return $user->customer_id !== null && (int) $estimate->customer_id === (int) $user->customer_id;
            }

            return $user->customer_id !== null && (int) $estimate->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $this->belongsToFleetCompany($user, $estimate->fleet_company_id);
        }

        return $user->hasPermissionTo('estimates.view') && $user->canAccessBranch($estimate->branch_id);
    }

    public function createForWorkOrder(User $user, WorkOrder $workOrder): bool
    {
        return (int) $workOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('estimates.create')
            && $user->canAccessBranch($workOrder->branch_id);
    }

    public function send(User $user, Estimate $estimate): bool
    {
        return (int) $estimate->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('estimates.send')
            && $user->canAccessBranch($estimate->branch_id);
    }

    public function decidePortal(User $user, Estimate $estimate): bool
    {
        if ((int) $estimate->tenant_id !== (int) $user->tenant_id || ! $user->hasPermissionTo('estimates.approve')) {
            return false;
        }

        // Aturan Ketat Armada: Estimasi kendaraan armada HANYA boleh disetujui oleh PIC Fleet Manager perusahaan tersebut
        if ($estimate->fleet_company_id !== null) {
            return $user->isFleetManager()
                && $this->belongsToFleetCompany($user, $estimate->fleet_company_id);
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $estimate->customer_id === (int) $user->customer_id;
        }

        return ($user->isOwner() || $user->hasRole('manager')) && $user->canAccessBranch($estimate->branch_id);
    }

    public function recordManualDecision(User $user, Estimate $estimate): bool
    {
        return (int) $estimate->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('estimates.record_manual_approval')
            && $user->canAccessBranch($estimate->branch_id);
    }

    private function belongsToFleetCompany(User $user, ?int $fleetCompanyId): bool
    {
        if (! $fleetCompanyId) {
            return false;
        }

        if ((int) $user->fleet_company_id === (int) $fleetCompanyId) {
            return true;
        }

        return FleetUser::withoutGlobalScopes()
            ->where('fleet_company_id', $fleetCompanyId)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();
    }
}
