<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Models\VehicleService as CatalogServiceModel;
use App\Services\Booking\BookingDpService;
use App\Services\Booking\BookingService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingWebController extends Controller
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly BookingDpService $dpService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Booking::class);
        $user = $request->user();

        $query = Booking::query()->with(['customer', 'vehicle', 'branch', 'workOrder']);
        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where('fleet_company_id', $user->fleet_company_id ?? 0);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($date = $request->query('date')) {
            $query->whereDate('booking_date', $date);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('booking_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number', 'like', "%{$search}%"));
            });
        }

        $bookings = $query->latest('id')->paginate(15)->withQueryString();

        $selectedDate = (string) $request->query('slot_date', now()->toDateString());
        $activeBranch = $this->tenantContext->branch()
            ?? Branch::query()->where('status', 'active')->first();

        $slots = $activeBranch
            ? $this->bookingService->getSlotsForBranchDate($activeBranch, $selectedDate)
            : collect();

        $branches = ($user->isOwner() || $user->isCustomer() || $user->isFleetManager())
            ? Branch::query()->where('status', 'active')->orderBy('name')->get()
            : $user->branches()->where('branches.status', 'active')->get();

        $customers = $user->hasPermissionTo('customers.view')
            ? Customer::query()->where('status', 'active')->orderBy('name')->limit(200)->get()
            : collect();

        $vehiclesQuery = Vehicle::query()->where('status', 'active')->with('customer');
        if ($user->isCustomer()) {
            $vehiclesQuery->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $vehiclesQuery->where('fleet_company_id', $user->fleet_company_id ?? 0);
        }
        $vehicles = $vehiclesQuery->orderBy('plate_number')->limit(200)->get();

        $serviceCatalog = CatalogServiceModel::query()->where('is_active', true)->orderBy('name')->get();
        $enabledVehicleTypes = TenantVehicleType::query()->with('vehicleType')->where('is_enabled', true)->get();
        $dpSetting = $this->dpService->getSetting();

        return view('bookings.index', compact(
            'bookings',
            'slots',
            'selectedDate',
            'activeBranch',
            'branches',
            'customers',
            'vehicles',
            'serviceCatalog',
            'enabledVehicleTypes',
            'dpSetting'
        ));
    }

    public function store(StoreBookingRequest $request): RedirectResponse
    {
        $booking = $this->bookingService->createBooking($request->validated());

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Booking {$booking->booking_number} berhasil dibuat (Status: {$booking->statusEnum()->label()}).");
    }

    public function show(Booking $booking): View
    {
        $this->authorize('view', $booking);

        $booking->load([
            'customer',
            'vehicle.vehicleType',
            'branch',
            'services',
            'payments.proofFile',
            'payments.verifier',
            'payments.refunds',
            'statusHistories.changer',
            'checkin',
            'workOrder',
        ]);

        $dpSetting = $this->dpService->getSetting();

        return view('bookings.show', compact('booking', 'dpSetting'));
    }

    public function confirm(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        $this->bookingService->confirmBooking($booking, $request->input('notes'));

        return back()->with('status', 'Booking telah dikonfirmasi.');
    }

    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        $validated = $request->validate([
            'booking_date' => ['required', 'date'],
            'booking_time' => ['required', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->bookingService->rescheduleBooking(
            $booking,
            $validated['booking_date'],
            $validated['booking_time'],
            $validated['notes'] ?? null
        );

        return back()->with('status', 'Jadwal booking berhasil diperbarui.');
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('cancel', $booking);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->bookingService->cancelBooking($booking, $validated['reason']);

        return back()->with('status', 'Booking telah dibatalkan dan slot dikembalikan.');
    }
}
