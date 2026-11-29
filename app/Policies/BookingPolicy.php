<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('bookings.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, Booking $booking): bool
    {
        if ((int) $booking->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $booking->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null && (int) $booking->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('bookings.view') && $user->canAccessBranch($booking->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('bookings.create') || $user->isCustomer() || $user->isFleetManager();
    }

    public function update(User $user, Booking $booking): bool
    {
        if ((int) $booking->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $booking->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null && (int) $booking->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('bookings.update') && $user->canAccessBranch($booking->branch_id);
    }

    public function cancel(User $user, Booking $booking): bool
    {
        if ((int) $booking->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($user->isCustomer()) {
            return $user->customer_id !== null && (int) $booking->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $user->fleet_company_id !== null && (int) $booking->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('bookings.cancel') && $user->canAccessBranch($booking->branch_id);
    }
}
