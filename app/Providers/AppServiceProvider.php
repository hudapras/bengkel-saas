<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\FleetCompany;
use App\Models\Invoice;
use App\Models\MechanicAssignment;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sparepart;
use App\Models\StockOpname;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCheckin;
use App\Models\WorkOrder;
use App\Policies\BookingPaymentPolicy;
use App\Policies\BookingPolicy;
use App\Policies\BranchPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\EstimatePolicy;
use App\Policies\FleetCompanyPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\MechanicAssignmentPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\RolePolicy;
use App\Policies\SparepartPolicy;
use App\Policies\StockOpnamePolicy;
use App\Policies\StockTransferPolicy;
use App\Policies\UserPolicy;
use App\Policies\VehicleCheckinPolicy;
use App\Policies\VehiclePolicy;
use App\Policies\WorkOrderPolicy;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class, fn () => new TenantContext);
    }

    public function boot(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Booking::class, BookingPolicy::class);
        Gate::policy(BookingPayment::class, BookingPaymentPolicy::class);
        Gate::policy(VehicleCheckin::class, VehicleCheckinPolicy::class);
        Gate::policy(WorkOrder::class, WorkOrderPolicy::class);
        Gate::policy(Estimate::class, EstimatePolicy::class);
        Gate::policy(MechanicAssignment::class, MechanicAssignmentPolicy::class);
        Gate::policy(Sparepart::class, SparepartPolicy::class);
        Gate::policy(StockOpname::class, StockOpnamePolicy::class);
        Gate::policy(StockTransfer::class, StockTransferPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(FleetCompany::class, FleetCompanyPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);

        // Integrasikan pemeriksaan string permission langsung dengan Laravel Gate (@can / $user->can)
        Gate::after(function (User $user, string $ability, ?bool $result, array $arguments): ?bool {
            if ($result !== null) {
                return $result;
            }

            if ($arguments === [] && str_contains($ability, '.')) {
                return $user->hasPermissionTo($ability);
            }

            return null;
        });

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(8)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('otp-approval', function (Request $request): Limit {
            $tokenParam = (string) $request->route('token', 'global');

            return Limit::perMinute(10)->by($tokenParam.'|'.$request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('webhooks', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->path().'|'.$request->ip());
        });
    }
}
