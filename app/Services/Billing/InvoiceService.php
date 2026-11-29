<?php

namespace App\Services\Billing;

use App\Enums\BookingPaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\WorkOrderStatus;
use App\Integrations\Payment\SandboxPaymentGatewayProvider;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\TenantDpSetting;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class InvoiceService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly TenantStorageService $storageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Menerbitkan Invoice resmi dari item Work Order yang telah disetujui, serta mengalokasikan DP Booking secara otomatis (Aturan Wajib #9).
     *
     * @param  array<string, mixed>  $data
     */
    public function issueFromWorkOrder(WorkOrder $workOrder, array $data = [], ?int $replacesInvoiceId = null): Invoice
    {
        return DB::transaction(function () use ($workOrder, $data, $replacesInvoiceId): Invoice {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if ($lockedWo->status === WorkOrderStatus::Cancelled->value) {
                throw ValidationException::withMessages([
                    'work_order' => ['Tidak dapat menerbitkan invoice untuk Work Order yang telah dibatalkan.'],
                ]);
            }

            if (! $lockedWo->has_approved_estimate) {
                throw ValidationException::withMessages([
                    'work_order' => ['Invoice hanya dapat diterbitkan apabila estimasi Work Order telah disetujui.'],
                ]);
            }

            $existingActive = Invoice::withoutGlobalScopes()
                ->where('work_order_id', $lockedWo->id)
                ->where('status', '!=', InvoiceStatus::Voided->value)
                ->exists();

            if ($existingActive) {
                throw ValidationException::withMessages([
                    'work_order' => ['Work Order ini sudah memiliki invoice aktif. Gunakan fitur Void & Reissue jika perlu koreksi tagihan.'],
                ]);
            }

            $approvedItems = WorkOrderItem::withoutGlobalScopes()
                ->where('work_order_id', $lockedWo->id)
                ->where('is_approved', true)
                ->where('work_status', '!=', 'cancelled')
                ->orderBy('id')
                ->get();

            if ($approvedItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Work Order belum memiliki rincian item yang disetujui untuk ditagihkan.'],
                ]);
            }

            $branch = Branch::withoutTenantScope()->findOrFail($lockedWo->branch_id);
            $tenant = $this->tenantContext->tenant();
            $actor = $this->tenantContext->user();

            $subtotalServices = 0.0;
            $subtotalParts = 0.0;
            $additionalFees = 0.0;
            $discountSum = 0.0;
            $taxSum = 0.0;
            $grandTotal = 0.0;

            foreach ($approvedItems as $it) {
                $gross = round((float) $it->qty * (float) $it->unit_price, 2);
                $disc = (float) $it->discount_amount;
                $net = round($gross - $disc, 2);

                if ($it->item_type === 'service') {
                    $subtotalServices = round($subtotalServices + $net, 2);
                } elseif ($it->item_type === 'sparepart') {
                    $subtotalParts = round($subtotalParts + $net, 2);
                } else {
                    $additionalFees = round($additionalFees + $net, 2);
                }

                $discountSum = round($discountSum + $disc, 2);
                $taxSum = round($taxSum + (float) $it->tax_amount, 2);
                $grandTotal = round($grandTotal + (float) $it->subtotal, 2);
            }

            if ($lockedWo->is_warranty_rework && $grandTotal <= 0) {
                throw ValidationException::withMessages([
                    'work_order' => ['Work Order perbaikan klaim garansi murni (Rp 0 beban pelanggan) tidak menerbitkan invoice penjualan agar tidak menggandakan pendapatan.'],
                ]);
            }

            $invPrefix = $branch->invoice_prefix ?: 'INV';
            $invoiceNumber = $this->sequenceService->nextNumber('INV', $branch->id, $invPrefix);

            $invoice = Invoice::query()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'replaces_invoice_id' => $replacesInvoiceId,
                'customer_id' => $lockedWo->customer_id,
                'fleet_company_id' => $lockedWo->fleet_company_id,
                'vehicle_id' => $lockedWo->vehicle_id,
                'invoice_number' => $invoiceNumber,
                'status' => InvoiceStatus::Issued->value,
                'payment_term_type' => 'cash',
                'due_date' => ! empty($data['due_date']) ? $data['due_date'] : now()->toDateString(),
                'subtotal_services' => $subtotalServices,
                'subtotal_parts' => $subtotalParts,
                'additional_fees' => $additionalFees,
                'discount_amount' => $discountSum,
                'tax_rate' => (float) ($tenant?->tax_percentage ?? 11.0),
                'tax_amount' => $taxSum,
                'grand_total' => $grandTotal,
                'dp_allocated_amount' => 0,
                'paid_amount' => 0,
                'overpayment_amount' => 0,
                'balance_due' => $grandTotal,
                'issued_by' => $actor->id,
                'issued_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($approvedItems as $it) {
                InvoiceItem::query()->create([
                    'tenant_id' => $lockedWo->tenant_id,
                    'branch_id' => $lockedWo->branch_id,
                    'invoice_id' => $invoice->id,
                    'work_order_item_id' => $it->id,
                    'item_type' => $it->item_type,
                    'source_item_id' => $it->source_item_id,
                    'item_code_snapshot' => $it->item_code_snapshot,
                    'item_name' => $it->item_name,
                    'description' => $it->description,
                    'qty' => (float) $it->qty,
                    'unit_price' => (float) $it->unit_price,
                    'unit_cost_snapshot' => (float) $it->unit_cost_snapshot,
                    'discount_amount' => (float) $it->discount_amount,
                    'tax_rate' => (float) $it->tax_rate,
                    'tax_amount' => (float) $it->tax_amount,
                    'subtotal' => (float) $it->subtotal,
                ]);
            }

            $autoAllocateDp = array_key_exists('auto_allocate_dp', $data) ? (bool) $data['auto_allocate_dp'] : true;
            if ($autoAllocateDp && $lockedWo->booking_id) {
                $this->allocateAvailableBookingDpInternal($invoice, $lockedWo);
            } else {
                $this->recalculateInvoiceBalancesInternal($invoice, $lockedWo);
            }

            $this->auditLogger->log(
                action: $replacesInvoiceId ? 'invoice.reissued' : 'invoice.issued',
                module: 'invoices',
                entity: $invoice,
                newValues: [
                    'invoice_number' => $invoice->invoice_number,
                    'wo_number' => $lockedWo->wo_number,
                    'grand_total' => $invoice->grand_total,
                    'dp_allocated_amount' => $invoice->dp_allocated_amount,
                    'balance_due' => $invoice->balance_due,
                    'replaces_invoice_id' => $replacesInvoiceId,
                ],
                branchId: $lockedWo->branch_id,
            );

            return $invoice->fresh(['items', 'dpAllocations.bookingPayment', 'payments', 'refunds']);
        });
    }

    /**
     * ATURAN WAJIB #9: Mengalokasikan titipan DP Booking yang sah ke Invoice sebagai pengurang sisa tagihan (bukan pendapatan ganda!).
     */
    public function allocateAvailableBookingDp(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInv->work_order_id);

            if (! $lockedWo->booking_id) {
                return $lockedInv;
            }

            $this->allocateAvailableBookingDpInternal($lockedInv, $lockedWo);

            return $lockedInv->fresh(['items', 'dpAllocations.bookingPayment', 'payments']);
        });
    }

    /**
     * Mencatat pembayaran atas Invoice (tunai, transfer, QRIS, EDC) secara bertahap, penuh, atau lebih bayar dengan Idempotency-Key.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(Invoice $invoice, array $data, ?UploadedFile $proofFile = null): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $proofFile): Payment {
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ('INVPAY-'.$invoice->uuid.'-'.Str::uuid7())));

            $existing = Payment::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->invoice_id !== (int) $invoice->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency-Key sudah pernah digunakan pada invoice yang berbeda.'],
                    ]);
                }

                return $existing;
            }

            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInv->work_order_id);

            if ($lockedInv->status === InvoiceStatus::Voided->value) {
                throw ValidationException::withMessages([
                    'invoice' => ['Tidak dapat menerima pembayaran pada invoice yang telah dibatalkan (void).'],
                ]);
            }

            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Nominal pembayaran harus lebih besar dari nol.'],
                ]);
            }

            $currentBalance = (float) $lockedInv->balance_due;
            if ($currentBalance <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => ['Invoice ini sudah lunas sepenuhnya (sisa tagihan Rp 0).'],
                ]);
            }

            $actor = $this->tenantContext->user();
            $method = (string) ($data['payment_method'] ?? 'cash');
            $requiresVerification = ($data['requires_verification'] ?? false) === true;

            $storedProofId = null;
            if ($proofFile) {
                $storedProof = $this->storageService->storeUploadedFile($proofFile, 'invoice_payment_proof');
                $storedProofId = $storedProof->id;
            }

            $appliedAmount = $requiresVerification ? 0.0 : min($amount, $currentBalance);
            $overpayment = $requiresVerification ? 0.0 : max(0, round($amount - $currentBalance, 2));
            $status = $requiresVerification ? 'waiting_verification' : 'success';

            $payment = Payment::query()->create([
                'tenant_id' => $lockedInv->tenant_id,
                'branch_id' => $lockedInv->branch_id,
                'invoice_id' => $lockedInv->id,
                'work_order_id' => $lockedWo->id,
                'payment_number' => $this->sequenceService->nextNumber('PAY', $lockedInv->branch_id),
                'payment_method' => $method,
                'payment_reference' => $data['payment_reference'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'applied_amount' => $appliedAmount,
                'overpayment_amount' => $overpayment,
                'refunded_amount' => 0,
                'status' => $status,
                'proof_tenant_file_id' => $storedProofId,
                'received_by' => $actor?->id,
                'verified_by' => $requiresVerification ? null : $actor?->id,
                'paid_at' => $requiresVerification ? null : now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $this->recalculateInvoiceBalancesInternal($lockedInv, $lockedWo);

            $this->auditLogger->log(
                action: 'invoice.payment_recorded',
                module: 'invoices',
                entity: $payment,
                newValues: [
                    'invoice_number' => $lockedInv->invoice_number,
                    'payment_number' => $payment->payment_number,
                    'method' => $method,
                    'amount' => $amount,
                    'overpayment_amount' => $overpayment,
                    'balance_due_after' => $lockedInv->fresh()->balance_due,
                ],
                branchId: $lockedInv->branch_id,
            );

            return $payment->refresh();
        });
    }

    /**
     * Pengembalian dana (refund) atas pembayaran Invoice (mis. kembalian kelebihan bayar atau koreksi).
     */
    public function refundInvoicePayment(Payment $payment, float $amount, string $refundMethod, string $reason): PaymentRefund
    {
        return DB::transaction(function () use ($payment, $amount, $refundMethod, $reason): PaymentRefund {
            $lockedPay = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedPay->invoice_id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInv->work_order_id);

            if (! in_array($lockedPay->status, ['success', 'partially_refunded'], true)) {
                throw ValidationException::withMessages([
                    'payment' => ['Hanya pembayaran berstatus berhasil yang dapat di-refund.'],
                ]);
            }

            $maxRefundable = max(0, round((float) $lockedPay->amount - (float) $lockedPay->refunded_amount, 2));
            if ($amount <= 0 || $amount > $maxRefundable) {
                throw ValidationException::withMessages([
                    'amount' => ["Nominal refund melebihi sisa pembayaran yang dapat dikembalikan (maksimum Rp ".number_format($maxRefundable, 0, ',', '.').').'],
                ]);
            }

            $actor = $this->tenantContext->user();
            $gatewayRefundId = null;

            if ($lockedPay->payment_method === 'payment_gateway' || $refundMethod === 'payment_gateway') {
                try {
                    $gateway = app(SandboxPaymentGatewayProvider::class);
                    $gwResult = $gateway->refundTransaction($lockedPay, round($amount, 2), trim($reason));
                    $gatewayRefundId = $gwResult['provider_refund_id'] ?? null;
                } catch (Throwable $e) {
                    throw ValidationException::withMessages([
                        'gateway' => ['Gagal menghubungi konektor Payment Gateway saat memproses refund: '.$e->getMessage()],
                    ]);
                }
            }

            $refund = PaymentRefund::query()->create([
                'tenant_id' => $lockedInv->tenant_id,
                'branch_id' => $lockedInv->branch_id,
                'invoice_id' => $lockedInv->id,
                'payment_id' => $lockedPay->id,
                'refund_number' => $this->sequenceService->nextNumber('IRF', $lockedInv->branch_id),
                'amount' => round($amount, 2),
                'refund_method' => $refundMethod,
                'status' => 'completed',
                'reason' => trim($reason).($gatewayRefundId ? " [Gateway Ref: {$gatewayRefundId}]" : ''),
                'processed_by' => $actor->id,
                'refunded_at' => now(),
            ]);

            $newRefunded = round((float) $lockedPay->refunded_amount + $amount, 2);
            $lockedPay->update([
                'refunded_amount' => $newRefunded,
                'status' => $newRefunded >= (float) $lockedPay->amount ? 'refunded' : 'partially_refunded',
            ]);

            $this->recalculateInvoiceBalancesInternal($lockedInv, $lockedWo);

            $this->auditLogger->log(
                action: 'invoice.payment_refunded',
                module: 'invoices',
                entity: $refund,
                newValues: [
                    'invoice_number' => $lockedInv->invoice_number,
                    'refund_number' => $refund->refund_number,
                    'amount' => $amount,
                    'reason' => $reason,
                ],
                branchId: $lockedInv->branch_id,
            );

            return $refund;
        });
    }

    /**
     * PHASE 4F: Membuat sesi pembayaran online penuh atau parsial untuk Invoice menggunakan konektor PaymentGatewayInterface yang sama dengan DP Booking.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOnlinePaymentSession(Invoice $invoice, array $data = []): Payment
    {
        return DB::transaction(function () use ($invoice, $data): Payment {
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ('PG-INV-'.$invoice->uuid.'-'.Str::uuid7())));

            $existing = Payment::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->invoice_id !== (int) $invoice->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency-Key sudah pernah digunakan untuk transaksi invoice yang berbeda.'],
                    ]);
                }

                return $existing;
            }

            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);

            if ($lockedInv->status === InvoiceStatus::Voided->value) {
                throw ValidationException::withMessages([
                    'invoice' => ['Tidak dapat membuat sesi pembayaran online untuk invoice yang telah dibatalkan (void).'],
                ]);
            }

            $currentBalance = round((float) $lockedInv->balance_due, 2);
            if ($currentBalance <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => ['Invoice ini sudah lunas sepenuhnya (sisa tagihan Rp 0).'],
                ]);
            }

            $amount = isset($data['amount']) && $data['amount'] !== '' && $data['amount'] !== null
                ? round((float) $data['amount'], 2)
                : $currentBalance;

            if ($amount <= 0 || $amount > $currentBalance) {
                throw ValidationException::withMessages([
                    'amount' => ['Nominal pembayaran online harus lebih dari Rp 0 dan tidak melebihi sisa tagihan (Rp '.number_format($currentBalance, 0, ',', '.').').'],
                ]);
            }

            $gateway = app(SandboxPaymentGatewayProvider::class);
            $actor = $this->tenantContext->user();

            $payment = Payment::withoutGlobalScopes()->create([
                'tenant_id' => $lockedInv->tenant_id,
                'branch_id' => $lockedInv->branch_id,
                'invoice_id' => $lockedInv->id,
                'work_order_id' => $lockedInv->work_order_id,
                'payment_number' => $this->sequenceService->nextNumber('PAY', $lockedInv->branch_id),
                'payment_method' => 'payment_gateway',
                'gateway_provider' => $gateway->providerName(),
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'applied_amount' => 0,
                'overpayment_amount' => 0,
                'refunded_amount' => 0,
                'status' => 'pending',
                'received_by' => $actor?->id,
                'expires_at' => now()->addMinutes(60),
                'notes' => $data['notes'] ?? 'Sesi pembayaran online invoice dibuat.',
            ]);

            try {
                $session = $gateway->createPaymentSession($payment, [
                    'simulate_network_error' => ! empty($data['simulate_network_error']),
                ]);
            } catch (Throwable $e) {
                throw ValidationException::withMessages([
                    'gateway' => ['Gagal membuat sesi pembayaran online ke provider: '.$e->getMessage()],
                ]);
            }

            $payment->update([
                'provider_transaction_id' => $session['provider_transaction_id'],
                'payment_reference' => $session['payment_reference'] ?? $payment->payment_number,
                'gateway_payload' => [
                    'checkout_url' => $session['checkout_url'],
                    'expires_at' => $session['expires_at'],
                    'settlement_mode' => $session['settlement_mode'] ?? 'direct_tenant_merchant',
                ],
            ]);

            $this->auditLogger->log(
                action: 'invoice.online_payment_session_created',
                module: 'invoices',
                entity: $payment,
                newValues: [
                    'invoice_number' => $lockedInv->invoice_number,
                    'payment_number' => $payment->payment_number,
                    'provider_transaction_id' => $payment->provider_transaction_id,
                    'amount' => $payment->amount,
                ],
                branchId: $lockedInv->branch_id,
            );

            return $payment->fresh();
        });
    }

    /**
     * PHASE 4F: Memproses webhook inbound pembayaran Invoice menggunakan verifikasi HMAC-SHA256 pada konektor yang sama.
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
            ? Payment::withoutGlobalScopes()->where('provider_transaction_id', $providerTxId)->first()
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
                'invoice_id' => $payment?->invoice_id,
                'payment_id' => $payment?->id,
                'signature_valid' => false,
                'processing_status' => 'rejected_signature',
                'headers_snapshot' => $safeHeaders,
                'payload' => $decoded,
                'notes' => 'Signature HMAC-SHA256 pembayaran online invoice tidak cocok.',
                'received_at' => now(),
            ]);

            abort(401, 'Signature webhook payment gateway tidak sah.');
        }

        if (! $payment) {
            throw ValidationException::withMessages([
                'provider_transaction_id' => ['Transaksi pembayaran invoice tidak ditemukan.'],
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
                        'invoice_id' => $payment->invoice_id,
                        'payment_id' => $payment->id,
                        'signature_valid' => true,
                        'processing_status' => 'duplicate_ignored',
                        'headers_snapshot' => $safeHeaders,
                        'payload' => $decoded,
                        'notes' => 'Event webhook pembayaran invoice duplikat diabaikan secara idempoten.',
                        'received_at' => now(),
                        'processed_at' => now(),
                    ]);

                    return [
                        'duplicate' => true,
                        'payment_status' => $payment->fresh()->status,
                    ];
                }
            }

            $lockedPay = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedPay->invoice_id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInv->work_order_id);
            $alreadyProcessed = false;

            if ($txStatus === 'success') {
                if (in_array($lockedPay->status, ['success', 'partially_refunded', 'refunded'], true)) {
                    $alreadyProcessed = true;
                } else {
                    $remainingBefore = $lockedInv->status === InvoiceStatus::Voided->value
                        ? 0.0
                        : max(0.0, round((float) $lockedInv->balance_due, 2));

                    $applied = min((float) $lockedPay->amount, $remainingBefore);
                    $overpay = max(0.0, round((float) $lockedPay->amount - $applied, 2));

                    $lockedPay->update([
                        'status' => 'success',
                        'applied_amount' => $applied,
                        'overpayment_amount' => $overpay,
                        'paid_at' => now(),
                        'notes' => $overpay > 0
                            ? 'Pembayaran online masuk saat/setelah invoice telah lunas atau void; dicatat sebagai kelebihan bayar.'
                            : 'Pembayaran online invoice terkonfirmasi otomatis melalui webhook Payment Gateway.',
                    ]);

                    if ($lockedInv->status === InvoiceStatus::Voided->value) {
                        $lockedInv->update([
                            'overpayment_amount' => round((float) $lockedInv->overpayment_amount + $overpay, 2),
                        ]);
                    } else {
                        $this->recalculateInvoiceBalancesInternal($lockedInv, $lockedWo);
                    }
                }
            } elseif (in_array($txStatus, ['failed', 'expired'], true)) {
                if ($lockedPay->status === 'pending') {
                    $lockedPay->update(['status' => $txStatus]);
                } else {
                    $alreadyProcessed = true;
                }
            }

            PaymentWebhookLog::query()->create([
                'tenant_id' => $lockedPay->tenant_id,
                'provider' => $gateway->providerName(),
                'webhook_event_id' => $eventId ?: null,
                'provider_transaction_id' => $providerTxId,
                'invoice_id' => $lockedInv->id,
                'payment_id' => $lockedPay->id,
                'signature_valid' => true,
                'processing_status' => $alreadyProcessed ? 'duplicate_ignored' : 'processed',
                'headers_snapshot' => $safeHeaders,
                'payload' => $decoded,
                'notes' => $alreadyProcessed
                    ? 'Transaksi pembayaran invoice sudah diproses sebelumnya; webhook diabaikan.'
                    : "Webhook pembayaran invoice '{$txStatus}' berhasil diproses.",
                'received_at' => now(),
                'processed_at' => now(),
            ]);

            return [
                'duplicate' => $alreadyProcessed,
                'payment_status' => $lockedPay->fresh()->status,
                'invoice_status' => $lockedInv->fresh()->status,
                'balance_due' => (float) $lockedInv->fresh()->balance_due,
            ];
        });
    }

    /**
     * ATURAN WAJIB #8: Persetujuan Pembayaran Tempo (Piutang) khusus Manager / Owner agar kendaraan dapat diserahkan & WO diselesaikan.
     *
     * @param  array<string, mixed>  $data
     */
    public function approveCreditTempo(Invoice $invoice, User $approver, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $approver, $data): Invoice {
            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInv->work_order_id);

            if ($lockedInv->status === InvoiceStatus::Voided->value) {
                throw ValidationException::withMessages([
                    'invoice' => ['Invoice void tidak dapat diajukan pembayaran tempo.'],
                ]);
            }

            if ((float) $lockedInv->balance_due <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => ['Invoice sudah lunas sehingga tidak memerlukan persetujuan tempo.'],
                ]);
            }

            $lockedInv->update([
                'payment_term_type' => 'credit_tempo',
                'due_date' => $data['due_date'],
                'status' => InvoiceStatus::CreditApproved->value,
                'credit_approved_by' => $approver->id,
                'credit_approved_at' => now(),
                'credit_approval_notes' => $data['notes'] ?? 'Pembayaran tempo disetujui Manager.',
            ]);

            $lockedWo->update([
                'invoice_settled_or_credit_approved' => true,
            ]);

            $this->auditLogger->log(
                action: 'invoice.credit_tempo_approved',
                module: 'invoices',
                entity: $lockedInv,
                newValues: [
                    'invoice_number' => $lockedInv->invoice_number,
                    'due_date' => $data['due_date'],
                    'balance_due' => $lockedInv->balance_due,
                    'approved_by' => $approver->id,
                ],
                branchId: $lockedInv->branch_id,
            );

            return $lockedInv->fresh(['items', 'dpAllocations.bookingPayment', 'payments', 'creditApprover']);
        });
    }

    /**
     * ATURAN WAJIB #7: Pembatalan (Void) Invoice disertai alasan wajib & opsi penerbitan ulang (Reissue) tanpa menghapus invoice lama!
     *
     * @return array{voided_invoice: Invoice, reissued_invoice: ?Invoice}
     */
    public function voidAndOptionallyReissue(Invoice $invoice, string $reason, bool $reissue = false): array
    {
        return DB::transaction(function () use ($invoice, $reason, $reissue): array {
            $lockedInv = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInv->work_order_id);

            if ($lockedInv->status === InvoiceStatus::Voided->value) {
                throw ValidationException::withMessages([
                    'invoice' => ['Invoice ini sudah berstatus dibatalkan (void).'],
                ]);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages([
                    'reason' => ['Pembatalan (void) invoice wajib menyertakan alasan yang jelas.'],
                ]);
            }

            if ($lockedWo->status === WorkOrderStatus::Completed->value) {
                throw ValidationException::withMessages([
                    'work_order' => ['Invoice dari Work Order yang telah Selesai penuh tidak dapat di-void secara sepihak.'],
                ]);
            }

            if ((float) $lockedInv->paid_amount > 0) {
                throw ValidationException::withMessages([
                    'payments' => ['Invoice telah memiliki pembayaran masuk sebesar Rp '.number_format((float) $lockedInv->paid_amount, 0, ',', '.').'. Lakukan refund pembayaran terlebih dahulu sebelum membatalkan invoice.'],
                ]);
            }

            // Balikkan (reverse) alokasi DP Booking agar saldo DP kembali utuh ke Booking dan siap dialokasikan ke invoice pengganti!
            $activeAllocations = PaymentAllocation::withoutGlobalScopes()
                ->where('invoice_id', $lockedInv->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($activeAllocations as $alloc) {
                $bp = BookingPayment::withoutGlobalScopes()->lockForUpdate()->find($alloc->booking_payment_id);
                if ($bp) {
                    $bp->update([
                        'allocated_amount' => max(0, round((float) $bp->allocated_amount - (float) $alloc->amount, 2)),
                    ]);
                }

                $alloc->update([
                    'status' => 'reversed',
                    'reversed_at' => now(),
                ]);
            }

            $actor = $this->tenantContext->user();

            $lockedInv->update([
                'status' => InvoiceStatus::Voided->value,
                'dp_allocated_amount' => 0,
                'balance_due' => 0,
                'voided_by' => $actor?->id,
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ]);

            $lockedWo->update([
                'invoice_settled_or_credit_approved' => false,
            ]);

            $this->auditLogger->log(
                action: 'invoice.voided',
                module: 'invoices',
                entity: $lockedInv,
                newValues: [
                    'invoice_number' => $lockedInv->invoice_number,
                    'void_reason' => trim($reason),
                    'reissue_requested' => $reissue,
                ],
                branchId: $lockedInv->branch_id,
            );

            $reissued = null;
            if ($reissue) {
                $reissued = $this->issueFromWorkOrder(
                    workOrder: $lockedWo,
                    data: ['notes' => "Terbit ulang menggantikan Invoice {$lockedInv->invoice_number}."],
                    replacesInvoiceId: $lockedInv->id,
                );
            }

            return [
                'voided_invoice' => $lockedInv->fresh(),
                'reissued_invoice' => $reissued,
            ];
        });
    }

    private function allocateAvailableBookingDpInternal(Invoice $lockedInv, WorkOrder $lockedWo): void
    {
        if (! $lockedWo->booking_id) {
            $this->recalculateInvoiceBalancesInternal($lockedInv, $lockedWo);

            return;
        }

        $bookingPayments = BookingPayment::withoutGlobalScopes()
            ->where('booking_id', $lockedWo->booking_id)
            ->whereIn('status', [
                BookingPaymentStatus::Success->value,
                BookingPaymentStatus::PartiallyRefunded->value,
            ])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $actor = $this->tenantContext->user();
        $stillNeeded = max(0, round((float) $lockedInv->grand_total - (float) $lockedInv->dp_allocated_amount - (float) $lockedInv->paid_amount, 2));

        foreach ($bookingPayments as $bp) {
            if ($stillNeeded <= 0) {
                break;
            }

            $alreadyRefunded = (float) $bp->refunds()->where('status', 'completed')->sum('amount');
            $availableDp = max(0, round((float) $bp->amount - (float) $bp->allocated_amount - $alreadyRefunded, 2));

            if ($availableDp <= 0) {
                continue;
            }

            $toAllocate = min($availableDp, $stillNeeded);

            PaymentAllocation::withoutGlobalScopes()->create([
                'tenant_id' => $lockedInv->tenant_id,
                'branch_id' => $lockedInv->branch_id,
                'invoice_id' => $lockedInv->id,
                'booking_payment_id' => $bp->id,
                'amount' => $toAllocate,
                'status' => 'active',
                'allocated_by' => $actor?->id,
                'allocated_at' => now(),
                'notes' => "Alokasi otomatis DP {$bp->payment_number} ke Invoice {$lockedInv->invoice_number}.",
            ]);

            $bp->update([
                'allocated_amount' => round((float) $bp->allocated_amount + $toAllocate, 2),
            ]);

            $stillNeeded = round($stillNeeded - $toAllocate, 2);
        }

        $this->recalculateInvoiceBalancesInternal($lockedInv, $lockedWo);
    }

    private function recalculateInvoiceBalancesInternal(Invoice $lockedInv, WorkOrder $lockedWo): void
    {
        if ($lockedInv->status === InvoiceStatus::Voided->value) {
            return;
        }

        $dpAllocated = (float) PaymentAllocation::withoutGlobalScopes()
            ->where('invoice_id', $lockedInv->id)
            ->where('status', 'active')
            ->sum('amount');

        $payments = Payment::withoutGlobalScopes()
            ->where('invoice_id', $lockedInv->id)
            ->whereIn('status', ['success', 'partially_refunded', 'refunded'])
            ->get();

        $grossReceived = 0.0;
        $totalRefunded = 0.0;
        foreach ($payments as $p) {
            $grossReceived = round($grossReceived + (float) $p->amount, 2);
            $totalRefunded = round($totalRefunded + (float) $p->refunded_amount, 2);
        }

        $netCashReceived = max(0, round($grossReceived - $totalRefunded, 2));
        $neededAfterDp = max(0, round((float) $lockedInv->grand_total - $dpAllocated, 2));
        $paidApplied = min($netCashReceived, $neededAfterDp);
        $overpayment = max(0, round($netCashReceived - $neededAfterDp, 2));
        $balanceDue = max(0, round((float) $lockedInv->grand_total - $dpAllocated - $paidApplied, 2));

        $newStatus = match (true) {
            $balanceDue <= 0 => InvoiceStatus::Paid->value,
            $lockedInv->payment_term_type === 'credit_tempo' && $lockedInv->credit_approved_by !== null => InvoiceStatus::CreditApproved->value,
            ($dpAllocated + $paidApplied) > 0 => InvoiceStatus::PartiallyPaid->value,
            default => InvoiceStatus::Issued->value,
        };

        $lockedInv->update([
            'dp_allocated_amount' => $dpAllocated,
            'paid_amount' => $paidApplied,
            'overpayment_amount' => $overpayment,
            'balance_due' => $balanceDue,
            'status' => $newStatus,
        ]);

        $settledOrApproved = $balanceDue <= 0 || $newStatus === InvoiceStatus::CreditApproved->value;
        $lockedWo->update([
            'invoice_settled_or_credit_approved' => $settledOrApproved,
        ]);
    }
}
