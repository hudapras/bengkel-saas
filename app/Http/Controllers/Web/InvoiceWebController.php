<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\WorkOrder;
use App\Services\Billing\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceWebController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
    ) {}

    public function index(Request $request): View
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

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number', 'like', "%{$search}%"));
            });
        }

        $invoices = $query->latest('id')->paginate(15)->withQueryString();

        return view('invoices.index', compact('invoices'));
    }

    public function show(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);

        $invoice->load([
            'tenant',
            'branch',
            'customer',
            'fleetCompany',
            'vehicle',
            'workOrder',
            'replacesInvoice',
            'issuer',
            'creditApprover',
            'voider',
            'items',
            'dpAllocations.bookingPayment',
            'payments.receiver',
            'payments.refunds',
            'refunds.processor',
        ]);

        return view('invoices.show', compact('invoice'));
    }

    public function printA4(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);
        $invoice->load(['tenant', 'branch', 'customer', 'vehicle', 'workOrder', 'items', 'dpAllocations.bookingPayment', 'payments']);

        return view('invoices.print-a4', compact('invoice'));
    }

    public function printThermal(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);
        $invoice->load(['tenant', 'branch', 'customer', 'vehicle', 'workOrder', 'items', 'dpAllocations.bookingPayment', 'payments']);

        return view('invoices.print-thermal', compact('invoice'));
    }

    public function storeFromWorkOrder(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('createForWorkOrder', [Invoice::class, $workOrder]);

        $validated = $request->validate([
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $invoice = $this->invoiceService->issueFromWorkOrder($workOrder, $validated);

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', "Invoice {$invoice->invoice_number} berhasil diterbitkan (DP Booking otomatis dialokasikan bila tersedia).");
    }

    public function storePayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('pay', $invoice);

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'manual_transfer', 'qris', 'edc_card'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $this->invoiceService->recordPayment($invoice, $validated, $request->file('proof_file'));

        return back()->with('status', 'Pembayaran invoice berhasil dicatat.');
    }

    public function createOnlinePayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('requestOnlinePayment', $invoice);

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $payment = $this->invoiceService->createOnlinePaymentSession($invoice, $validated);

        return back()->with('status', "Tautan pembayaran online {$payment->payment_number} berhasil dibuat (Ref: {$payment->provider_transaction_id}).");
    }

    public function refundPayment(Request $request, Payment $payment): RedirectResponse
    {
        $invoice = Invoice::query()->findOrFail($payment->invoice_id);
        $this->authorize('pay', $invoice);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'refund_method' => ['required', Rule::in(['cash', 'bank_transfer', 'payment_gateway'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->invoiceService->refundInvoicePayment(
            payment: $payment,
            amount: (float) $validated['amount'],
            refundMethod: $validated['refund_method'],
            reason: $validated['reason'],
        );

        return back()->with('status', 'Pengembalian dana (refund) berhasil dicatat.');
    }

    public function approveCredit(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('approveCredit', $invoice);

        $validated = $request->validate([
            'due_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->invoiceService->approveCreditTempo($invoice, $request->user(), $validated);

        return back()->with('status', 'Pembayaran tempo (piutang) telah disetujui Manager.');
    }

    public function voidAndReissue(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('void', $invoice);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'reissue' => ['nullable', 'boolean'],
        ]);

        $res = $this->invoiceService->voidAndOptionallyReissue(
            invoice: $invoice,
            reason: $validated['reason'],
            reissue: $request->boolean('reissue'),
        );

        if ($res['reissued_invoice']) {
            return redirect()
                ->route('invoices.show', $res['reissued_invoice'])
                ->with('status', "Invoice lama dibatalkan (void) dan telah diterbitkan ulang sebagai {$res['reissued_invoice']->invoice_number}.");
        }

        return back()->with('status', 'Invoice telah dibatalkan (void).');
    }
}
