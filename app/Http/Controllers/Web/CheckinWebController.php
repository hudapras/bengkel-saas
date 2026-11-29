<?php

namespace App\Http\Controllers\Web;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checkin\StoreVehicleCheckinRequest;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Models\VehicleCheckin;
use App\Services\Booking\BookingDpService;
use App\Services\Checkin\VehicleCheckinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CheckinWebController extends Controller
{
    public function __construct(
        private readonly VehicleCheckinService $checkinService,
        private readonly BookingDpService $dpService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', VehicleCheckin::class);

        $checkins = VehicleCheckin::query()
            ->with(['customer', 'vehicle.vehicleType', 'receiver', 'workOrder'])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $selectedBooking = null;
        if ($bookingId = $request->query('booking_id')) {
            $selectedBooking = Booking::query()
                ->with(['customer', 'vehicle.vehicleType'])
                ->find((int) $bookingId);
        }

        $readyBookings = Booking::query()
            ->with(['customer', 'vehicle'])
            ->where('status', BookingStatus::Confirmed->value)
            ->whereDoesntHave('checkin')
            ->orderBy('booking_date')
            ->orderBy('booking_time')
            ->limit(50)
            ->get();

        $customers = Customer::query()->where('status', 'active')->orderBy('name')->limit(200)->get();
        $vehicles = Vehicle::query()->with(['customer', 'vehicleType'])->where('status', 'active')->orderBy('plate_number')->limit(200)->get();

        $targetVehicleTypeId = $selectedBooking?->vehicle?->vehicle_type_id
            ?? $vehicles->first()?->vehicle_type_id;

        $typeConfig = $targetVehicleTypeId
            ? TenantVehicleType::query()->where('vehicle_type_id', $targetVehicleTypeId)->first()
            : null;

        $checklistTemplate = $typeConfig?->checklist_config ?? [
            'Kondisi Body',
            'Kaca & Spion',
            'Lampu & Kelistrikan',
            'Ban & Velg',
            'Interior & Kelengkapan Kendaraan',
        ];

        $photoCategories = $this->dpService->getSetting()->resolvedPhotoCategories();

        return view('checkins.index', compact(
            'checkins',
            'selectedBooking',
            'readyBookings',
            'customers',
            'vehicles',
            'checklistTemplate',
            'photoCategories'
        ));
    }

    public function store(StoreVehicleCheckinRequest $request): RedirectResponse
    {
        $photos = $request->file('photos', []);
        $result = $this->checkinService->processCheckin(
            $request->validated(),
            is_array($photos) ? $photos : []
        );

        return redirect()
            ->route('work-orders.show', $result['work_order'])
            ->with('status', "Check-in {$result['checkin']->checkin_number} selesai dan Work Order {$result['work_order']->wo_number} berhasil diterbitkan.");
    }

    public function show(VehicleCheckin $checkin): View
    {
        $this->authorize('view', $checkin);
        $checkin->load([
            'customer',
            'vehicle.vehicleType',
            'booking',
            'receiver',
            'inspection.items',
            'photos.tenantFile',
            'odometerReading',
            'workOrder',
        ]);

        return view('checkins.show', compact('checkin'));
    }
}
