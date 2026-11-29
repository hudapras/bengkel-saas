<?php

namespace App\Http\Controllers\Web;

use App\Enums\BookingPaymentStatus;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\TenantVehicleType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCheckin;
use App\Models\WorkOrder;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardWebController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user()->loadMissing('roles');
        $tenant = $this->tenantContext->tenant()->load('currentSubscription.plan');
        $activeBranch = $this->tenantContext->branch();

        // Portal khusus Pelanggan & Fleet Manager (hanya data miliknya sendiri)
        if ($user->isCustomer() || $user->isFleetManager()) {
            $myVehiclesQuery = Vehicle::query()->with(['vehicleType', 'customer']);
            $myBookingsQuery = Booking::query()->with(['vehicle', 'branch'])->latest('id')->limit(10);
            $myWoQuery = WorkOrder::query()->with(['vehicle', 'branch'])->latest('id')->limit(10);

            if ($user->isCustomer()) {
                $myVehiclesQuery->where('customer_id', $user->customer_id ?? 0);
                $myBookingsQuery->where('customer_id', $user->customer_id ?? 0);
                $myWoQuery->where('customer_id', $user->customer_id ?? 0);
                $pendingEstimates = Estimate::query()
                    ->with(['currentVersion', 'vehicle', 'workOrder'])
                    ->where('customer_id', $user->customer_id ?? 0)
                    ->whereNull('fleet_company_id')
                    ->where('status', 'waiting_approval')
                    ->latest('id')
                    ->get();
            } else {
                $myVehiclesQuery->where('fleet_company_id', $user->fleet_company_id ?? 0);
                $myBookingsQuery->where('fleet_company_id', $user->fleet_company_id ?? 0);
                $myWoQuery->where('fleet_company_id', $user->fleet_company_id ?? 0);
                $pendingEstimates = Estimate::query()
                    ->with(['currentVersion', 'vehicle', 'workOrder'])
                    ->where('fleet_company_id', $user->fleet_company_id ?? 0)
                    ->where('status', 'waiting_approval')
                    ->latest('id')
                    ->get();
            }

            return view('dashboard.portal', [
                'tenant' => $tenant,
                'user' => $user,
                'myVehicles' => $myVehiclesQuery->latest('id')->get(),
                'myBookings' => $myBookingsQuery->get(),
                'myWorkOrders' => $myWoQuery->get(),
                'pendingEstimates' => $pendingEstimates,
            ]);
        }

        $today = now()->toDateString();

        // Seluruh angka operasional aktual dari database (tanpa dummy data)
        $operational = [
            'bookings_today' => Booking::query()->whereDate('booking_date', $today)->count(),
            'checkins_today' => VehicleCheckin::query()->whereDate('checked_in_at', $today)->count(),
            'wo_waiting_approval' => WorkOrder::query()->where('status', WorkOrderStatus::WaitingApproval->value)->count(),
            'wo_in_progress' => WorkOrder::query()->where('status', WorkOrderStatus::InProgress->value)->count(),
            'wo_waiting_parts' => WorkOrder::query()->where('status', WorkOrderStatus::WaitingParts->value)->count(),
            'wo_waiting_qc' => WorkOrder::query()->where('status', WorkOrderStatus::Qc->value)->count(),
            'wo_ready_for_pickup' => WorkOrder::query()->where('status', WorkOrderStatus::ReadyForPickup->value)->count(),
            'dp_received_today' => (float) BookingPayment::query()
                ->where('status', BookingPaymentStatus::Success->value)
                ->whereDate('paid_at', $today)
                ->sum('amount'),
            'dp_waiting_verification' => BookingPayment::query()
                ->where('status', BookingPaymentStatus::WaitingVerification->value)
                ->count(),
            'receivables_total' => (float) Invoice::query()
                ->where('status', '!=', 'voided')
                ->sum('balance_due'),
        ];

        $stats = [
            'total_branches' => $user->isOwner()
                ? Branch::query()->count()
                : count($this->tenantContext->allowedBranchIds()),
            'active_branches' => Branch::query()->where('status', 'active')->count(),
            'total_users' => User::query()->forCurrentTenant()->where('status', 'active')->count(),
            'total_customers' => Customer::query()->count(),
            'total_vehicles' => Vehicle::query()->count(),
            'enabled_vehicle_types' => TenantVehicleType::query()->where('is_enabled', true)->count(),
            'odometer_alerts' => Vehicle::query()->where('odometer_needs_verification', true)->count(),
        ];

        $recentWorkOrders = collect();
        if ($user->hasPermissionTo('work_orders.view')) {
            $recentWoQuery = WorkOrder::query()->with(['customer', 'vehicle']);
            if ($user->isPureMechanic()) {
                $recentWoQuery->where(function ($mq) use ($user): void {
                    $mq->whereHas('mechanicAssignments', fn ($aq) => $aq->where('mechanic_id', $user->id)->where('status', '!=', 'cancelled'))
                        ->orWhereHas('items', fn ($iq) => $iq->where('mechanic_id', $user->id));
                });
            }
            $recentWorkOrders = $recentWoQuery->latest('id')->take(6)->get();
        }

        $recentActivities = $user->hasPermissionTo('audit_logs.view')
            ? AuditLog::query()
                ->with(['user', 'branch'])
                ->where('tenant_id', $tenant->id)
                ->latest('id')
                ->take(6)
                ->get()
            : collect();

        return view('dashboard.index', compact(
            'tenant',
            'user',
            'activeBranch',
            'operational',
            'stats',
            'recentWorkOrders',
            'recentActivities'
        ));
    }

    public function switchBranch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
        ]);

        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        if (! $request->user()->canAccessBranch($branch)) {
            abort(403, 'Anda tidak memiliki akses pada cabang tersebut.');
        }

        $request->session()->put('active_branch_id', $branch->id);

        return back()->with('status', "Cabang aktif berhasil dialihkan ke {$branch->name}.");
    }

    public function globalSearch(Request $request): View
    {
        $keyword = trim((string) $request->query('q', ''));
        $user = $request->user();

        $customers = collect();
        $vehicles = collect();
        $workOrders = collect();

        if ($keyword !== '') {
            if ($user->hasPermissionTo('customers.view')) {
                $customers = Customer::query()
                    ->where(fn ($q) => $q->where('name', 'like', "%{$keyword}%")
                        ->orWhere('phone', 'like', "%{$keyword}%")
                        ->orWhere('customer_code', 'like', "%{$keyword}%"))
                    ->take(15)
                    ->get();
            }

            if ($user->hasPermissionTo('vehicles.view')) {
                $vehicles = Vehicle::query()
                    ->with(['customer', 'vehicleType'])
                    ->where(fn ($q) => $q->where('plate_number', 'like', "%{$keyword}%")
                        ->orWhere('vin', 'like', "%{$keyword}%")
                        ->orWhere('brand', 'like', "%{$keyword}%")
                        ->orWhere('model', 'like', "%{$keyword}%"))
                    ->take(15)
                    ->get();
            }

            if ($user->hasPermissionTo('work_orders.view')) {
                $woQuery = WorkOrder::query()
                    ->with(['customer', 'vehicle'])
                    ->where('wo_number', 'like', "%{$keyword}%");

                if ($user->isCustomer()) {
                    $woQuery->where('customer_id', $user->customer_id ?? 0);
                } elseif ($user->isFleetManager()) {
                    $woQuery->where('fleet_company_id', $user->fleet_company_id ?? 0);
                } elseif ($user->isPureMechanic()) {
                    $woQuery->where(function ($mq) use ($user): void {
                        $mq->whereHas('mechanicAssignments', fn ($aq) => $aq->where('mechanic_id', $user->id)->where('status', '!=', 'cancelled'))
                            ->orWhereHas('items', fn ($iq) => $iq->where('mechanic_id', $user->id));
                    });
                }

                $workOrders = $woQuery->take(10)->get();
            }
        }

        return view('search.results', compact('keyword', 'customers', 'vehicles', 'workOrders'));
    }
}
