<?php

namespace App\Policies;

use App\Models\BookingPayment;
use App\Models\User;

class BookingPaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('booking_payments.view') || $user->isCustomer() || $user->isFleetManager();
    }

    public function view(User $user, BookingPayment $payment): bool
    {
        if ((int) $payment->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        $booking = $payment->booking;
        if ($user->isCustomer()) {
            return $booking && (int) $booking->customer_id === (int) $user->customer_id;
        }

        if ($user->isFleetManager()) {
            return $booking && (int) $booking->fleet_company_id === (int) $user->fleet_company_id;
        }

        return $user->hasPermissionTo('booking_payments.view') && $user->canAccessBranch($payment->branch_id);
    }

    public function verify(User $user, BookingPayment $payment): bool
    {
        return (int) $payment->tenant_id === (int) $user->tenant_id
            && $user->hasPermissionTo('booking_payments.verify')
            && $user->canAccessBranch($payment->branch_id);
    }
}
