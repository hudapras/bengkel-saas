<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Booking\SubmitBookingPaymentRequest;
use App\Http\Requests\Booking\UpdateDpSettingRequest;
use App\Http\Resources\BookingPaymentResource;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Services\Booking\BookingDpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingPaymentApiController extends ApiController
{
    public function __construct(
        private readonly BookingDpService $dpService,
    ) {}

    public function showSettings(Request $request): JsonResponse
    {
        if (! $request->user()?->hasPermissionTo('booking_payments.view') && ! $request->user()?->isCustomer() && ! $request->user()?->isFleetManager()) {
            abort(403);
        }

        return $this->success($this->dpService->getSetting(), 'Pengaturan DP berhasil dimuat.');
    }

    public function updateSettings(UpdateDpSettingRequest $request): JsonResponse
    {
        $updated = $this->dpService->updateSetting($request->validated());

        return $this->success($updated, 'Pengaturan DP bengkel berhasil diperbarui.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BookingPayment::class);
        $user = $request->user();

        $query = BookingPayment::query()->with(['booking', 'proofFile']);

        if ($user->isCustomer()) {
            $query->whereHas('booking', fn ($q) => $q->where('customer_id', $user->customer_id ?? 0));
        } elseif ($user->isFleetManager()) {
            $query->whereHas('booking', fn ($q) => $q->where('fleet_company_id', $user->fleet_company_id ?? 0));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(BookingPaymentResource::collection($paginator), $paginator, 'Daftar pembayaran DP berhasil dimuat.');
    }

    public function store(SubmitBookingPaymentRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        $data = $request->validated();
        if ($headerKey = $request->header('Idempotency-Key')) {
            $data['idempotency_key'] = $headerKey;
        }

        if ($data['payment_method'] === 'cash') {
            $payment = $this->dpService->recordCashPayment($booking, $data);

            return $this->success(new BookingPaymentResource($payment), 'Pembayaran DP tunai berhasil dicatat.', 201);
        }

        if ($data['payment_method'] === 'payment_gateway') {
            $payment = $this->dpService->createGatewayCheckout($booking, $data);

            return $this->success([
                'id' => $payment->id,
                'uuid' => $payment->uuid,
                'payment_number' => $payment->payment_number,
                'payment_method' => $payment->payment_method,
                'provider_transaction_id' => $payment->provider_transaction_id,
                'status' => $payment->status,
                'amount' => (float) $payment->amount,
                'checkout_url' => $payment->gateway_payload['checkout_url'] ?? null,
                'expires_at' => $payment->gateway_payload['expires_at'] ?? null,
            ], 'Sesi pembayaran Payment Gateway Sandbox berhasil dibuat.', 201);
        }

        $payment = $this->dpService->submitManualTransferProof($booking, $data, $request->file('proof_file'));

        return $this->success(
            new BookingPaymentResource($payment->load('proofFile')),
            'Bukti transfer berhasil diunggah dan sedang menunggu verifikasi kasir/owner.',
            201
        );
    }

    public function verify(Request $request, BookingPayment $payment): JsonResponse
    {
        $this->authorize('verify', $payment);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->dpService->verifyManualTransfer(
            $payment,
            $validated['decision'],
            $validated['notes'] ?? null
        );

        return $this->success(new BookingPaymentResource($updated), 'Verifikasi bukti transfer DP berhasil diproses.');
    }

    public function refund(Request $request, BookingPayment $payment): JsonResponse
    {
        $this->authorize('verify', $payment);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'refund_method' => ['required', Rule::in(['cash', 'manual_transfer'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $refund = $this->dpService->refundDpPayment(
            $payment,
            (float) $validated['amount'],
            $validated['refund_method'],
            $validated['reason']
        );

        return $this->success($refund, 'Pengembalian dana (refund) DP berhasil dicatat.', 201);
    }
}
