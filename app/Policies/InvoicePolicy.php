<?php

namespace App\Policies;

use App\Models\FleetUser;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WorkOrder;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('invoices.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if ((int) $invoice->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $invoice->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null && (int) $invoice->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('invoices.view') && $user->canAccessBranch($invoice->branch_id);
    }

    public function createForWorkOrder(User $user, WorkOrder $workOrder): bool
    {
        return (int) $workOrder->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('invoices.create')
            && $user->canAccessBranch($workOrder->branch_id);
    }

    public function pay(User $user, Invoice $invoice): bool
    {
        return (int) $invoice->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('invoices.pay')
            && $user->canAccessBranch($invoice->branch_id);
    }

    public function requestOnlinePayment(User $user, Invoice $invoice): bool
    {
        if ((int) $invoice->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $invoice->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            if ($user->fleet_company_id !== null && (int) $invoice->fleet_company_id === (int) $user->fleet_company_id) {
                return true;
            }

            return $invoice->fleet_company_id !== null
                && FleetUser::withoutGlobalScopes()
                    ->where('fleet_company_id', $invoice->fleet_company_id)
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->exists();
        }

        return $user->hasPermissionTo('invoices.pay') && $user->canAccessBranch($invoice->branch_id);
    }

    public function void(User $user, Invoice $invoice): bool
    {
        return (int) $invoice->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('invoices.void')
            && $user->canAccessBranch($invoice->branch_id);
    }

    public function approveCredit(User $user, Invoice $invoice): bool
    {
        return (int) $invoice->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('invoices.approve_credit')
            && $user->canAccessBranch($invoice->branch_id);
    }
}
