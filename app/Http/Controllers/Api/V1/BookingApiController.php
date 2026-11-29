<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Booking\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Branch;
use App\Services\Booking\BookingService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingApiController extends ApiController
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function slots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'date' => ['required', 'date'],
        ]);

        $branchId = (int) ($validated['branch_id'] ?? $this->tenantContext->branchId());
        $branch = Branch::withoutTenantScope()
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->findOrFail($branchId);

        $slots = $this->bookingService->getSlotsForBranchDate($branch, $validated['date']);

        return $this->success($slots, 'Ketersediaan slot jadwal berhasil dimuat.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Booking::class);
        $user = $request->user();

        $query = Booking::query()->with(['customer', 'vehicle', 'services']);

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

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(BookingResource::collection($paginator), $paginator, 'Daftar booking berhasil dimuat.');
    }

    public function store(StoreBookingRequest $request): JsonResponse
    {
        $booking = $this->bookingService->createBooking($request->validated());

        return $this->success(new BookingResource($booking), 'Booking servis berhasil dibuat.', 201);
    }

    public function show(Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        return $this->success(
            new BookingResource($booking->load(['customer', 'vehicle', 'services', 'payments.proofFile', 'workOrder'])),
            'Detail booking berhasil dimuat.'
        );
    }

    public function confirm(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        $updated = $this->bookingService->confirmBooking($booking, $request->input('notes'));

        return $this->success(new BookingResource($updated), 'Booking berhasil dikonfirmasi.');
    }

    public function reschedule(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        $validated = $request->validate([
            'booking_date' => ['required', 'date'],
            'booking_time' => ['required', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->bookingService->rescheduleBooking(
            $booking,
            $validated['booking_date'],
            $validated['booking_time'],
            $validated['notes'] ?? null
        );

        return $this->success(new BookingResource($updated), 'Jadwal booking berhasil diperbarui.');
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('cancel', $booking);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $cancelled = $this->bookingService->cancelBooking($booking, $validated['reason']);

        return $this->success(new BookingResource($cancelled), 'Booking berhasil dibatalkan.');
    }
}
