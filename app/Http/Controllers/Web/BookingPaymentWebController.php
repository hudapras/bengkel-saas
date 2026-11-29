<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\SubmitBookingPaymentRequest;
use App\Http\Requests\Booking\UpdateDpSettingRequest;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Services\Booking\BookingDpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingPaymentWebController extends Controller
{
    public function __construct(
        private readonly BookingDpService $dpService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', BookingPayment::class);
        $user = $request->user();

        $query = BookingPayment::query()->with(['booking.customer', 'booking.vehicle', 'proofFile', 'verifier']);

        if ($user->isCustomer()) {
            $query->whereHas('booking', fn ($q) => $q->where('customer_id', $user->customer_id ?? 0));
        } elseif ($user->isFleetManager()) {
            $query->whereHas('booking', fn ($q) => $q->where('fleet_company_id', $user->fleet_company_id ?? 0));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $payments = $query->latest('id')->paginate(15)->withQueryString();
        $dpSetting = $this->dpService->getSetting();

        return view('booking-payments.index', compact('payments', 'dpSetting'));
    }

    public function updateSettings(UpdateDpSettingRequest $request): RedirectResponse
    {
        $this->dpService->updateSetting($request->validated());

        return back()->with('status', 'Pengaturan kebijakan DP bengkel berhasil disimpan.');
    }

    public function store(SubmitBookingPaymentRequest $request, Booking $booking): RedirectResponse
    {
        $this->authorize('view', $booking);
        $data = $request->validated();

        if ($data['payment_method'] === 'cash') {
            $this->dpService->recordCashPayment($booking, $data);

            return back()->with('status', 'Pembayaran DP Tunai telah dicatat dan mengonfirmasi booking.');
        }

        $this->dpService->submitManualTransferProof($booking, $data, $request->file('proof_file'));

        return back()->with('status', 'Bukti transfer berhasil diunggah. Status: Menunggu Verifikasi Kasir/Owner.');
    }

    public function verify(Request $request, BookingPayment $payment): RedirectResponse
    {
        $this->authorize('verify', $payment);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->dpService->verifyManualTransfer($payment, $validated['decision'], $validated['notes'] ?? null);

        return back()->with('status', $validated['decision'] === 'approve'
            ? 'Bukti transfer DP disetujui dan status booking telah Terkonfirmasi.'
            : 'Bukti transfer DP ditolak.');
    }

    public function refund(Request $request, BookingPayment $payment): RedirectResponse
    {
        $this->authorize('verify', $payment);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'refund_method' => ['required', Rule::in(['cash', 'manual_transfer'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->dpService->refundDpPayment(
            $payment,
            (float) $validated['amount'],
            $validated['refund_method'],
            $validated['reason']
        );

        return back()->with('status', 'Pengembalian dana (refund) DP berhasil dicatat.');
    }
}
