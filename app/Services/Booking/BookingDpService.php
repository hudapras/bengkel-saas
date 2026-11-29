<?php

namespace App\Services\Booking;

use App\Enums\BookingPaymentStatus;
use App\Enums\BookingStatus;
use App\Integrations\Payment\SandboxPaymentGatewayProvider;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingPaymentRefund;
use App\Models\BookingStatusHistory;
use App\Models\PaymentWebhookLog;
use App\Models\TenantDpSetting;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class BookingDpService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly TenantStorageService $storageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getSetting(): TenantDpSetting
    {
        $tenant = $this->tenantContext->tenant();

        return TenantDpSetting::query()->firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'dp_mode' => 'none',
                'calculation_type' => 'fixed',
                'fixed_amount' => 100000,
                'percentage_value' => 20,
                'payment_deadline_minutes' => 120,
                'refundable_before_hours' => 24,
                'refund_policy_notes' => 'DP dapat dikembalikan apabila pembatalan dilakukan minimal 24 jam sebelum jadwal servis.',
                'bank_accounts' => [
                    ['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => $tenant->business_name ?: $tenant->name],
                ],
                'checkin_photo_categories' => TenantDpSetting::defaultPhotoCategories(),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSetting(array $data): TenantDpSetting
    {
        $setting = $this->getSetting();
        $old = $setting->only(['dp_mode', 'calculation_type', 'fixed_amount', 'percentage_value', 'payment_deadline_minutes']);

        $bankAccounts = $setting->bank_accounts ?? [];
        if (isset($data['bank_accounts']) && is_array($data['bank_accounts'])) {
            $bankAccounts = array_values(array_filter($data['bank_accounts'], fn ($b) => ! empty($b['bank_name']) && ! empty($b['account_number'])));
        }

        $photoCategories = $setting->checkin_photo_categories;
        if (isset($data['checkin_photo_categories']) && is_array($data['checkin_photo_categories'])) {
            $photoCategories = $data['checkin_photo_categories'];
        }

            if (isset($data['webhook_secret']) && is_string($data['webhook_secret']) && trim($data['webhook_secret']) !== '') {
                $setting->webhook_secret = trim($data['webhook_secret']);
            }
            if (array_key_exists('sandbox_gateway_enabled', $data)) {
                $setting->sandbox_gateway_enabled = (bool) $data['sandbox_gateway_enabled'];
            }

            $setting->update([
            'dp_mode' => $data['dp_mode'] ?? $setting->dp_mode,
            'calculation_type' => $data['calculation_type'] ?? $setting->calculation_type,
            'fixed_amount' => isset($data['fixed_amount']) ? (float) $data['fixed_amount'] : $setting->fixed_amount,
            'percentage_value' => isset($data['percentage_value']) ? (float) $data['percentage_value'] : $setting->percentage_value,
            'payment_deadline_minutes' => isset($data['payment_deadline_minutes']) ? (int) $data['payment_deadline_minutes'] : $setting->payment_deadline_minutes,
            'refundable_before_hours' => isset($data['refundable_before_hours']) ? (int) $data['refundable_before_hours'] : $setting->refundable_before_hours,
            'refund_policy_notes' => array_key_exists('refund_policy_notes', $data) ? $data['refund_policy_notes'] : $setting->refund_policy_notes,
            'bank_accounts' => $bankAccounts,
            'checkin_photo_categories' => $photoCategories,
            'updated_by' => $this->tenantContext->user()?->id,
        ]);

        $this->auditLogger->log(
            action: 'dp_settings.updated',
            module: 'booking_payments',
            entity: $setting,
            oldValues: $old,
            newValues: $setting->only(['dp_mode', 'calculation_type', 'fixed_amount', 'percentage_value', 'payment_deadline_minutes']),
        );

        return $setting->refresh();
    }

    public function calculateRequiredDp(TenantDpSetting $setting, float $estimatedTotal): float
    {
        if ($setting->dp_mode === 'none') {
            return 0.0;
        }

        if ($setting->calculation_type === 'percentage') {
            $pct = max(0, min(100, (float) $setting->percentage_value));
            $computed = round($estimatedTotal * ($pct / 100), 2);

            return $computed > 0 ? $computed : (float) $setting->fixed_amount;
        }

        return max(0, (float) $setting->fixed_amount);
    }

    /**
     * Membuat sesi pembayaran DP via Payment Gateway Sandbox tanpa membocorkan secret key ke frontend.
     *
     * @param  array<string, mixed>  $data
     */
    public function createGatewayCheckout(Booking $booking, array $data): BookingPayment
    {
        return DB::transaction(function () use ($booking, $data): BookingPayment {
            $idempotencyKey = (string) ($data['idempotency_key'] ?? ('PG-'.$booking->uuid.'-'.Str::uuid7()));
            $existing = BookingPayment::withoutGlobalScopes()
                ->where('tenant_id', $booking->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->booking_id !== (int) $booking->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency-Key sudah pernah digunakan untuk transaksi booking yang berbeda.'],
                    ]);
                }

                return $existing;
            }

            $lockedBooking = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($booking->id);
            if (in_array($lockedBooking->status, [BookingStatus::Cancelled->value, BookingStatus::Expired->value], true)) {
                throw ValidationException::withMessages([
                    'booking' => ['Tidak dapat membuat sesi pembayaran DP untuk booking yang telah dibatalkan atau kedaluwarsa.'],
                ]);
            }

            $gateway = app(SandboxPaymentGatewayProvider::class);
            $actor = $this->tenantContext->user();

            $payment = BookingPayment::query()->create([
                'tenant_id' => $lockedBooking->tenant_id,
                'branch_id' => $lockedBooking->branch_id,
                'booking_id' => $lockedBooking->id,
                'payment_number' => $this->sequenceService->nextNumber('DP', $lockedBooking->branch_id),
                'payment_method' => 'payment_gateway',
                'gateway_provider' => $gateway->providerName(),
                'idempotency_key' => $idempotencyKey,
                'amount' => (float) $data['amount'],
                'status' => BookingPaymentStatus::Pending->value,
                'submitted_by' => $actor?->id,
                'submitted_at' => now(),
                'expires_at' => now()->addMinutes(60),
            ]);

            $session = $gateway->createPaymentSession($payment);
            $payment->update([
                'provider_transaction_id' => $session['provider_transaction_id'],
                'payment_reference' => $session['payment_reference'] ?? $payment->payment_number,
                'gateway_payload' => [
                    'checkout_url' => $session['checkout_url'],
                    'expires_at' => $session['expires_at'],
                ],
            ]);

            $this->auditLogger->log(
                action: 'booking_payment.gateway_session_created',
                module: 'booking_payments',
                entity: $payment,
                newValues: [
                    'booking_number' => $lockedBooking->booking_number,
                    'provider_transaction_id' => $payment->provider_transaction_id,
                    'amount' => $payment->amount,
                ],
                branchId: $lockedBooking->branch_id,
            );

            return $payment->fresh();
        });
    }

    /**
     * Memproses webhook inbound Payment Gateway Sandbox dengan verifikasi HMAC-SHA256 & deduplikasi idempoten.
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    public function handleSandboxWebhook(string $rawPayload, array $headers): array
    {
        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'payload' => ['Format JSON payload webhook tidak valid.'],
            ]);
        }

        $providerTxId = (string) ($decoded['provider_transaction_id'] ?? '');
        $eventId = (string) ($decoded['event_id'] ?? '');
        $txStatus = strtolower((string) ($decoded['status'] ?? ''));

        $payment = $providerTxId !== ''
            ? BookingPayment::withoutGlobalScopes()->where('provider_transaction_id', $providerTxId)->first()
            : null;

        $tenantId = $payment?->tenant_id;
        $secret = 'sandbox-webhook-secret';
        if ($tenantId) {
            $dpSetting = TenantDpSetting::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
            if ($dpSetting && ! empty($dpSetting->webhook_secret)) {
                $secret = $dpSetting->webhook_secret;
            }
        }

        $gateway = app(SandboxPaymentGatewayProvider::class);
        $safeHeaders = [
            'user-agent' => $headers['user-agent'] ?? $headers['User-Agent'] ?? null,
            'signature_present' => ! empty($headers['x-sandbox-signature'] ?? $headers['X-Sandbox-Signature'] ?? ''),
        ];

        if (! $gateway->verifyWebhookSignature($rawPayload, $headers, ['webhook_secret' => $secret])) {
            PaymentWebhookLog::query()->create([
                'tenant_id' => $tenantId,
                'provider' => $gateway->providerName(),
                'webhook_event_id' => $eventId ?: null,
                'provider_transaction_id' => $providerTxId ?: null,
                'booking_payment_id' => $payment?->id,
                'signature_valid' => false,
                'processing_status' => 'rejected_signature',
                'headers_snapshot' => $safeHeaders,
                'payload' => $decoded,
                'notes' => 'Signature HMAC-SHA256 tidak cocok.',
                'received_at' => now(),
            ]);

            abort(401, 'Signature webhook payment gateway tidak sah.');
        }

        if (! $payment) {
            throw ValidationException::withMessages([
                'provider_transaction_id' => ['Transaksi pembayaran tidak ditemukan.'],
            ]);
        }

        return DB::transaction(function () use ($gateway, $payment, $eventId, $providerTxId, $txStatus, $safeHeaders, $decoded): array {
            if ($eventId !== '') {
                $duplicate = PaymentWebhookLog::query()
                    ->where('provider', $gateway->providerName())
                    ->where('webhook_event_id', $eventId)
                    ->where('processing_status', 'processed')
                    ->lockForUpdate()
                    ->exists();

                if ($duplicate) {
                    PaymentWebhookLog::query()->create([
                        'tenant_id' => $payment->tenant_id,
                        'provider' => $gateway->providerName(),
                        'webhook_event_id' => $eventId,
                        'provider_transaction_id' => $providerTxId,
                        'booking_payment_id' => $payment->id,
                        'signature_valid' => true,
                        'processing_status' => 'duplicate_ignored',
                        'headers_snapshot' => $safeHeaders,
                        'payload' => $decoded,
                        'notes' => 'Event webhook duplikat diabaikan secara idempoten.',
                        'received_at' => now(),
                        'processed_at' => now(),
                    ]);

                    return [
                        'duplicate' => true,
                        'payment_status' => $payment->fresh()->status,
                    ];
                }
            }

            $lockedPayment = BookingPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            $lockedBooking = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedPayment->booking_id);
            $alreadySettledDuplicate = false;

            if ($txStatus === 'success') {
                if ($lockedPayment->status === BookingPaymentStatus::Success->value) {
                    $alreadySettledDuplicate = true;
                } else {
                    $isSlotReleased = in_array($lockedBooking->status, [
                        BookingStatus::Cancelled->value,
                        BookingStatus::Expired->value,
                    ], true);

                    $lockedPayment->update([
                        'status' => BookingPaymentStatus::Success->value,
                        'overpayment_amount' => $isSlotReleased ? $lockedPayment->amount : $lockedPayment->overpayment_amount,
                        'paid_at' => now(),
                        'verified_at' => now(),
                        'verification_notes' => $isSlotReleased
                            ? 'Webhook pembayaran diterima terlambat setelah slot booking dilepas; dicatat sebagai kelebihan bayar.'
                            : 'Pembayaran DP terkonfirmasi otomatis melalui webhook Payment Gateway Sandbox.',
                    ]);

                    $this->recalculateBookingDpAndAutoConfirm(
                        $lockedBooking,
                        'Pembayaran DP online berhasil diverifikasi via webhook.'
                    );
                }
            } elseif (in_array($txStatus, ['failed', 'expired'], true)) {
                if ($lockedPayment->status === BookingPaymentStatus::Pending->value) {
                    $lockedPayment->update([
                        'status' => $txStatus === 'expired'
                            ? BookingPaymentStatus::Expired->value
                            : BookingPaymentStatus::Failed->value,
                    ]);
                    $this->recalculateBookingDpAndAutoConfirm($lockedBooking, null);
                } elseif (in_array($lockedPayment->status, [BookingPaymentStatus::Failed->value, BookingPaymentStatus::Expired->value, BookingPaymentStatus::Success->value], true)) {
                    $alreadySettledDuplicate = true;
                }
            }

            PaymentWebhookLog::query()->create([
                'tenant_id' => $lockedPayment->tenant_id,
                'provider' => $gateway->providerName(),
                'webhook_event_id' => $eventId ?: null,
                'provider_transaction_id' => $providerTxId,
                'booking_payment_id' => $lockedPayment->id,
                'signature_valid' => true,
                'processing_status' => $alreadySettledDuplicate ? 'duplicate_ignored' : 'processed',
                'headers_snapshot' => $safeHeaders,
                'payload' => $decoded,
                'notes' => $alreadySettledDuplicate
                    ? 'Transaksi pembayaran sudah diproses sebelumnya; webhook ulang diabaikan secara idempoten.'
                    : "Webhook {$txStatus} berhasil diproses.",
                'received_at' => now(),
                'processed_at' => now(),
            ]);

            return [
                'duplicate' => $alreadySettledDuplicate,
                'payment_status' => $lockedPayment->fresh()->status,
                'booking_status' => $lockedBooking->fresh()->status,
            ];
        });
    }

    /**
     * Pencatatan pembayaran DP Tunai secara langsung oleh Kasir/SA/Owner.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordCashPayment(Booking $booking, array $data): BookingPayment
    {
        return DB::transaction(function () use ($booking, $data): BookingPayment {
            $idempotencyKey = (string) ($data['idempotency_key'] ?? ('CASH-'.$booking->uuid.'-'.Str::uuid7()));
            $existing = BookingPayment::withoutGlobalScopes()
                ->where('tenant_id', $booking->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->booking_id !== (int) $booking->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency-Key sudah pernah digunakan untuk transaksi booking yang berbeda.'],
                    ]);
                }

                return $existing;
            }

            $lockedBooking = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($booking->id);
            if (in_array($lockedBooking->status, [BookingStatus::Cancelled->value, BookingStatus::Expired->value], true)) {
                throw ValidationException::withMessages([
                    'booking' => ['Tidak dapat menerima DP untuk booking yang telah dibatalkan atau kedaluwarsa.'],
                ]);
            }

            $actor = $this->tenantContext->user();
            $amount = (float) $data['amount'];

            $payment = BookingPayment::query()->create([
                'tenant_id' => $lockedBooking->tenant_id,
                'branch_id' => $lockedBooking->branch_id,
                'booking_id' => $lockedBooking->id,
                'payment_number' => $this->sequenceService->nextNumber('DP', $lockedBooking->branch_id),
                'payment_method' => 'cash',
                'payment_reference' => $data['payment_reference'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'status' => BookingPaymentStatus::Success->value,
                'submitted_by' => $actor?->id,
                'submitted_at' => now(),
                'verified_by' => $actor?->id,
                'verified_at' => now(),
                'verification_notes' => $data['notes'] ?? 'Pembayaran DP tunai diterima langsung.',
                'paid_at' => now(),
            ]);

            $this->recalculateBookingDpAndAutoConfirm($lockedBooking, 'DP tunai diterima sah.');

            $this->auditLogger->log(
                action: 'booking_payment.cash_recorded',
                module: 'booking_payments',
                entity: $payment,
                newValues: ['booking_number' => $lockedBooking->booking_number, 'amount' => $amount, 'status' => 'success'],
                branchId: $lockedBooking->branch_id,
            );

            return $payment->refresh();
        });
    }

    /**
     * Unggah bukti transfer bank manual: status WAJIB menjadi 'waiting_verification'
     * (BUKAN otomatis 'success'!) dan menahan slot dari pelepasan otomatis.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitManualTransferProof(Booking $booking, array $data, UploadedFile $proofFile): BookingPayment
    {
        return DB::transaction(function () use ($booking, $data, $proofFile): BookingPayment {
            $idempotencyKey = (string) ($data['idempotency_key'] ?? ('TRF-'.$booking->uuid.'-'.Str::uuid7()));
            $existing = BookingPayment::withoutGlobalScopes()
                ->where('tenant_id', $booking->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->booking_id !== (int) $booking->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency-Key sudah pernah digunakan untuk transaksi booking yang berbeda.'],
                    ]);
                }

                return $existing;
            }

            $lockedBooking = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($booking->id);
            if (in_array($lockedBooking->status, [BookingStatus::Cancelled->value, BookingStatus::Expired->value], true)) {
                throw ValidationException::withMessages([
                    'booking' => ['Booking telah dibatalkan atau kedaluwarsa.'],
                ]);
            }

            $storedProof = $this->storageService->storeUploadedFile($proofFile, 'dp_transfer_proof');
            $actor = $this->tenantContext->user();

            $payment = BookingPayment::query()->create([
                'tenant_id' => $lockedBooking->tenant_id,
                'branch_id' => $lockedBooking->branch_id,
                'booking_id' => $lockedBooking->id,
                'payment_number' => $this->sequenceService->nextNumber('DP', $lockedBooking->branch_id),
                'payment_method' => 'manual_transfer',
                'payment_reference' => $data['payment_reference'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'amount' => (float) $data['amount'],
                'status' => BookingPaymentStatus::WaitingVerification->value,
                'bank_destination' => $data['bank_destination'] ?? null,
                'sender_bank_name' => $data['sender_bank_name'] ?? null,
                'sender_account_name' => $data['sender_account_name'] ?? null,
                'proof_tenant_file_id' => $storedProof->id,
                'submitted_by' => $actor?->id,
                'submitted_at' => now(),
            ]);

            $lockedBooking->update([
                'dp_status' => BookingPaymentStatus::WaitingVerification->value,
            ]);

            $this->auditLogger->log(
                action: 'booking_payment.transfer_proof_uploaded',
                module: 'booking_payments',
                entity: $payment,
                newValues: [
                    'booking_number' => $lockedBooking->booking_number,
                    'amount' => $payment->amount,
                    'status' => $payment->status,
                ],
                branchId: $lockedBooking->branch_id,
            );

            return $payment->refresh();
        });
    }

    /**
     * Verifikasi bukti transfer manual oleh Kasir / Manager / Owner.
     */
    public function verifyManualTransfer(BookingPayment $payment, string $decision, ?string $notes = null): BookingPayment
    {
        return DB::transaction(function () use ($payment, $decision, $notes): BookingPayment {
            $lockedPayment = BookingPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== BookingPaymentStatus::WaitingVerification->value) {
                throw ValidationException::withMessages([
                    'status' => ['Hanya pembayaran berstatus Menunggu Verifikasi yang dapat diproses.'],
                ]);
            }

            $lockedBooking = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedPayment->booking_id);
            $verifier = $this->tenantContext->user();

            if ($decision === 'approve') {
                $isSlotAlreadyReleased = in_array($lockedBooking->status, [
                    BookingStatus::Cancelled->value,
                    BookingStatus::Expired->value,
                ], true);

                $lockedPayment->update([
                    'status' => BookingPaymentStatus::Success->value,
                    'overpayment_amount' => $isSlotAlreadyReleased ? $lockedPayment->amount : $lockedPayment->overpayment_amount,
                    'verified_by' => $verifier?->id,
                    'verified_at' => now(),
                    'verification_notes' => $notes ?? ($isSlotAlreadyReleased
                        ? 'Dana diterima terlambat setelah slot dilepas; ditandai sebagai kelebihan bayar untuk direfund/dijadwal ulang.'
                        : 'Bukti transfer diverifikasi sah.'),
                    'paid_at' => now(),
                ]);

                $this->recalculateBookingDpAndAutoConfirm($lockedBooking, 'Bukti transfer DP telah diverifikasi oleh '.$verifier?->name);

                $this->auditLogger->log(
                    action: $isSlotAlreadyReleased ? 'booking_payment.late_after_slot_release' : 'booking_payment.verified_approved',
                    module: 'booking_payments',
                    entity: $lockedPayment,
                    newValues: [
                        'verified_by' => $verifier?->id,
                        'status' => 'success',
                        'booking_status' => $lockedBooking->status,
                        'overpayment_amount' => $lockedPayment->overpayment_amount,
                    ],
                    branchId: $lockedPayment->branch_id,
                );
            } else {
                $lockedPayment->update([
                    'status' => BookingPaymentStatus::Failed->value,
                    'verified_by' => $verifier?->id,
                    'verified_at' => now(),
                    'verification_notes' => $notes ?? 'Bukti transfer tidak sesuai / ditolak.',
                ]);

                $this->recalculateBookingDpAndAutoConfirm($lockedBooking, null);

                $this->auditLogger->log(
                    action: 'booking_payment.verified_rejected',
                    module: 'booking_payments',
                    entity: $lockedPayment,
                    newValues: ['verified_by' => $verifier?->id, 'status' => 'failed', 'notes' => $notes],
                    branchId: $lockedPayment->branch_id,
                );
            }

            return $lockedPayment->refresh();
        });
    }

    public function refundDpPayment(BookingPayment $payment, float $amount, string $refundMethod, string $reason): BookingPaymentRefund
    {
        return DB::transaction(function () use ($payment, $amount, $refundMethod, $reason): BookingPaymentRefund {
            $lockedPayment = BookingPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if (! in_array($lockedPayment->status, [BookingPaymentStatus::Success->value, BookingPaymentStatus::PartiallyRefunded->value], true)) {
                throw ValidationException::withMessages([
                    'payment' => ['Hanya pembayaran DP yang berstatus berhasil yang dapat di-refund.'],
                ]);
            }

            $alreadyRefunded = (float) $lockedPayment->refunds()->where('status', 'completed')->sum('amount');
            $maxRefundable = round((float) $lockedPayment->amount - (float) $lockedPayment->allocated_amount - $alreadyRefunded, 2);

            if ($amount <= 0 || $amount > $maxRefundable) {
                throw ValidationException::withMessages([
                    'amount' => ["Nominal refund melebihi saldo DP yang belum dialokasikan (maksimum Rp ".number_format($maxRefundable, 0, ',', '.').').'],
                ]);
            }

            $actor = $this->tenantContext->user();

            $refund = BookingPaymentRefund::query()->create([
                'tenant_id' => $lockedPayment->tenant_id,
                'branch_id' => $lockedPayment->branch_id,
                'booking_payment_id' => $lockedPayment->id,
                'refund_number' => $this->sequenceService->nextNumber('RFD', $lockedPayment->branch_id),
                'amount' => $amount,
                'refund_method' => $refundMethod,
                'status' => 'completed',
                'reason' => $reason,
                'requested_by' => $actor?->id,
                'processed_by' => $actor?->id,
                'refunded_at' => now(),
            ]);

            $newTotalRefunded = round($alreadyRefunded + $amount, 2);
            $newStatus = $newTotalRefunded >= (float) $lockedPayment->amount
                ? BookingPaymentStatus::Refunded->value
                : BookingPaymentStatus::PartiallyRefunded->value;

            $lockedPayment->update(['status' => $newStatus]);

            $lockedBooking = Booking::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedPayment->booking_id);
            $this->recalculateBookingDpAndAutoConfirm($lockedBooking, null);

            $this->auditLogger->log(
                action: 'booking_payment.refunded',
                module: 'booking_payments',
                entity: $refund,
                newValues: ['amount' => $amount, 'reason' => $reason, 'payment_status' => $newStatus],
                branchId: $lockedPayment->branch_id,
            );

            return $refund;
        });
    }

    private function recalculateBookingDpAndAutoConfirm(Booking $lockedBooking, ?string $confirmNote): void
    {
        $grossSuccess = (float) BookingPayment::withoutGlobalScopes()
            ->where('booking_id', $lockedBooking->id)
            ->whereIn('status', [
                BookingPaymentStatus::Success->value,
                BookingPaymentStatus::PartiallyRefunded->value,
                BookingPaymentStatus::Refunded->value,
            ])
            ->sum('amount');

        $totalRefunded = (float) BookingPaymentRefund::withoutGlobalScopes()
            ->whereHas('bookingPayment', fn ($q) => $q->where('booking_id', $lockedBooking->id))
            ->where('status', 'completed')
            ->sum('amount');

        $netPaid = max(0, round($grossSuccess - $totalRefunded, 2));
        $required = (float) $lockedBooking->dp_required_amount;

        $hasWaitingVerification = BookingPayment::withoutGlobalScopes()
            ->where('booking_id', $lockedBooking->id)
            ->where('status', BookingPaymentStatus::WaitingVerification->value)
            ->exists();

        $dpStatus = match (true) {
            $netPaid > 0 && $netPaid >= $required => 'paid',
            $totalRefunded > 0 && $netPaid === 0.0 => 'refunded',
            $totalRefunded > 0 && $netPaid > 0 => 'partially_refunded',
            $hasWaitingVerification => BookingPaymentStatus::WaitingVerification->value,
            $lockedBooking->dp_mode_snapshot === 'none' && $netPaid === 0.0 => 'not_required',
            default => 'unpaid',
        };

        $previousBookingStatus = $lockedBooking->status;
        $newBookingStatus = $previousBookingStatus;
        $confirmedAt = $lockedBooking->confirmed_at;

        if (
            in_array($previousBookingStatus, [BookingStatus::WaitingDp->value, BookingStatus::WaitingConfirmation->value], true)
            && $netPaid > 0
            && $netPaid >= $required
        ) {
            $newBookingStatus = BookingStatus::Confirmed->value;
            $confirmedAt = $confirmedAt ?? now();
        } elseif (
            $previousBookingStatus === BookingStatus::Confirmed->value
            && $lockedBooking->dp_mode_snapshot === 'mandatory'
            && $required > 0
            && $netPaid < $required
        ) {
            // Jika DP di-refund sehingga saldo sah kurang dari kewajiban DP sebelum check-in,
            // kembalikan status booking ke Menunggu DP agar konsisten dengan Aturan Wajib #8.
            $newBookingStatus = BookingStatus::WaitingDp->value;
            $confirmedAt = null;
            $confirmNote = 'Status booking dikembalikan ke Menunggu DP karena saldo DP bersih di bawah batas wajib pasca-refund.';
        }

        $lockedBooking->update([
            'dp_paid_amount' => $netPaid,
            'dp_status' => $dpStatus,
            'status' => $newBookingStatus,
            'confirmed_at' => $confirmedAt,
        ]);

        if ($previousBookingStatus !== $newBookingStatus) {
            BookingStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $lockedBooking->tenant_id,
                'branch_id' => $lockedBooking->branch_id,
                'booking_id' => $lockedBooking->id,
                'from_status' => $previousBookingStatus,
                'to_status' => $newBookingStatus,
                'changed_by' => $this->tenantContext->user()?->id,
                'notes' => $confirmNote ?? 'Status booking terkonfirmasi setelah pembayaran DP sah.',
                'created_at' => now(),
            ]);
        }
    }
}
