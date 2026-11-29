<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\WorkOrder;
use App\Services\Billing\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceApiController extends ApiController
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $user = $request->user();

        $query = Invoice::query()->with(['customer', 'vehicle', 'workOrder', 'branch']);

        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where('fleet_company_id', $user->fleet_company_id ?? 0);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));
        $mapped = $paginator->getCollection()->map(fn (Invoice $inv) => $this->formatInvoice($inv));

        return $this->paginated($mapped, $paginator, 'Daftar invoice berhasil dimuat.');
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);

        $invoice->load(['customer', 'vehicle', 'workOrder', 'branch', 'items', 'dpAllocations.bookingPayment', 'payments.refunds', 'refunds']);

        return $this->success($this->formatInvoice($invoice, true), 'Detail invoice berhasil dimuat.');
    }

    public function byWorkOrder(WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        $invoices = $workOrder->invoices()
            ->with(['items', 'dpAllocations.bookingPayment', 'payments.refunds', 'refunds'])
            ->get()
            ->map(fn (Invoice $inv) => $this->formatInvoice($inv, true));

        return $this->success($invoices, 'Daftar invoice Work Order berhasil dimuat.');
    }

    public function storeFromWorkOrder(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('createForWorkOrder', [Invoice::class, $workOrder]);

        $validated = $request->validate([
            'due_date' => ['nullable', 'date'],
            'auto_allocate_dp' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $invoice = $this->invoiceService->issueFromWorkOrder($workOrder, $validated);

        return $this->success($this->formatInvoice($invoice, true), "Invoice {$invoice->invoice_number} berhasil diterbitkan.", 201);
    }

    public function allocateDp(Invoice $invoice): JsonResponse
    {
        $this->authorize('pay', $invoice);

        $updated = $this->invoiceService->allocateAvailableBookingDp($invoice);

        return $this->success($this->formatInvoice($updated, true), 'Alokasi DP Booking ke Invoice berhasil diperbarui.');
    }

    public function storePayment(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('pay', $invoice);

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'manual_transfer', 'qris', 'edc_card'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'requires_verification' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        if ($headerKey = $request->header('Idempotency-Key')) {
            $validated['idempotency_key'] = $headerKey;
        }

        $payment = $this->invoiceService->recordPayment($invoice, $validated, $request->file('proof_file'));

        return $this->success([
            'payment_id' => $payment->id,
            'payment_number' => $payment->payment_number,
            'amount' => (float) $payment->amount,
            'applied_amount' => (float) $payment->applied_amount,
            'overpayment_amount' => (float) $payment->overpayment_amount,
            'status' => $payment->status,
            'invoice' => $this->formatInvoice($invoice->fresh(['items', 'dpAllocations.bookingPayment', 'payments', 'refunds']), true),
        ], 'Pembayaran invoice berhasil dicatat.', 201);
    }

    public function refundPayment(Request $request, Payment $payment): JsonResponse
    {
        $invoice = Invoice::query()->findOrFail($payment->invoice_id);
        $this->authorize('pay', $invoice);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'refund_method' => ['required', Rule::in(['cash', 'bank_transfer', 'payment_gateway'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $refund = $this->invoiceService->refundInvoicePayment(
            payment: $payment,
            amount: (float) $validated['amount'],
            refundMethod: $validated['refund_method'],
            reason: $validated['reason'],
        );

        return $this->success([
            'refund_id' => $refund->id,
            'refund_number' => $refund->refund_number,
            'amount' => (float) $refund->amount,
            'invoice' => $this->formatInvoice($invoice->fresh(['items', 'dpAllocations.bookingPayment', 'payments', 'refunds']), true),
        ], 'Pengembalian dana (refund) invoice berhasil dicatat.', 201);
    }

    public function createOnlinePayment(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('requestOnlinePayment', $invoice);

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'simulate_network_error' => ['nullable', 'boolean'],
        ]);

        $payment = $this->invoiceService->createOnlinePaymentSession($invoice, $validated);

        return $this->success([
            'payment_id' => $payment->id,
            'payment_number' => $payment->payment_number,
            'gateway_provider' => $payment->gateway_provider,
            'provider_transaction_id' => $payment->provider_transaction_id,
            'checkout_url' => $payment->gateway_payload['checkout_url'] ?? null,
            'amount' => (float) $payment->amount,
            'status' => $payment->status,
            'expires_at' => $payment->expires_at?->toIso8601String(),
        ], 'Sesi pembayaran online invoice berhasil dibuat.', 201);
    }

    public function approveCredit(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('approveCredit', $invoice);

        $validated = $request->validate([
            'due_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->invoiceService->approveCreditTempo($invoice, $request->user(), $validated);

        return $this->success($this->formatInvoice($updated, true), 'Pembayaran tempo (piutang) telah disetujui Manager.');
    }

    public function void(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('void', $invoice);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'reissue' => ['nullable', 'boolean'],
        ]);

        $result = $this->invoiceService->voidAndOptionallyReissue(
            invoice: $invoice,
            reason: $validated['reason'],
            reissue: (bool) ($validated['reissue'] ?? false),
        );

        return $this->success([
            'voided_invoice' => $this->formatInvoice($result['voided_invoice']),
            'reissued_invoice' => $result['reissued_invoice'] ? $this->formatInvoice($result['reissued_invoice'], true) : null,
        ], $result['reissued_invoice']
            ? "Invoice lama dibatalkan (void) dan diterbitkan ulang sebagai {$result['reissued_invoice']->invoice_number}."
            : 'Invoice berhasil dibatalkan (void).');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatInvoice(Invoice $inv, bool $detailed = false): array
    {
        $base = [
            'id' => $inv->id,
            'uuid' => $inv->uuid,
            'invoice_number' => $inv->invoice_number,
            'work_order_id' => $inv->work_order_id,
            'wo_number' => $inv->workOrder?->wo_number,
            'replaces_invoice_id' => $inv->replaces_invoice_id,
            'customer_name' => $inv->customer?->name,
            'plate_number' => $inv->vehicle?->plate_number,
            'status' => $inv->status,
            'status_label' => $inv->statusEnum()->label(),
            'payment_term_type' => $inv->payment_term_type,
            'due_date' => $inv->due_date?->toDateString(),
            'subtotal_services' => (float) $inv->subtotal_services,
            'subtotal_parts' => (float) $inv->subtotal_parts,
            'discount_amount' => (float) $inv->discount_amount,
            'tax_amount' => (float) $inv->tax_amount,
            'grand_total' => (float) $inv->grand_total,
            'dp_allocated_amount' => (float) $inv->dp_allocated_amount,
            'paid_amount' => (float) $inv->paid_amount,
            'overpayment_amount' => (float) $inv->overpayment_amount,
            'balance_due' => (float) $inv->balance_due,
            'void_reason' => $inv->void_reason,
            'issued_at' => $inv->issued_at?->toIso8601String(),
        ];

        if ($detailed) {
            $base['items'] = $inv->relationLoaded('items') ? $inv->items->map(fn ($it) => [
                'id' => $it->id,
                'item_type' => $it->item_type,
                'item_code_snapshot' => $it->item_code_snapshot,
                'item_name' => $it->item_name,
                'qty' => (float) $it->qty,
                'unit_price' => (float) $it->unit_price,
                'discount_amount' => (float) $it->discount_amount,
                'tax_amount' => (float) $it->tax_amount,
                'subtotal' => (float) $it->subtotal,
            ])->values() : [];

            $base['dp_allocations'] = $inv->relationLoaded('dpAllocations') ? $inv->dpAllocations->map(fn ($al) => [
                'id' => $al->id,
                'booking_payment_number' => $al->bookingPayment?->payment_number,
                'amount' => (float) $al->amount,
                'status' => $al->status,
            ])->values() : [];

            $base['payments'] = $inv->relationLoaded('payments') ? $inv->payments->map(fn ($py) => [
                'id' => $py->id,
                'payment_number' => $py->payment_number,
                'payment_method' => $py->payment_method,
                'amount' => (float) $py->amount,
                'applied_amount' => (float) $py->applied_amount,
                'overpayment_amount' => (float) $py->overpayment_amount,
                'refunded_amount' => (float) $py->refunded_amount,
                'status' => $py->status,
                'paid_at' => $py->paid_at?->toIso8601String(),
            ])->values() : [];
        }

        return $base;
    }
}
