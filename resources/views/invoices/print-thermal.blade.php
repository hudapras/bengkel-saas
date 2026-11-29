@php use App\Support\Format; @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Struk {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: monospace; width: 300px; margin: 16px auto; font-size: 12px; color: #111; }
        .line { border-top: 1px dashed #333; margin: 8px 0; }
        .row { display: flex; justify-content: space-between; margin: 3px 0; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:12px;text-align:center;">
        <button onclick="window.print()">Cetak Struk 80mm</button>
    </div>
    <div style="text-align:center;font-weight:bold;">{{ $invoice->tenant?->name }}</div>
    <div style="text-align:center;">{{ $invoice->branch?->name }}</div>
    <div class="line"></div>
    <div class="row"><span>Invoice:</span><span>{{ $invoice->invoice_number }}</span></div>
    <div class="row"><span>No. WO:</span><span>{{ $invoice->workOrder?->wo_number }}</span></div>
    <div class="row"><span>Plat:</span><span>{{ $invoice->vehicle?->plate_number }}</span></div>
    <div class="row"><span>Pelanggan:</span><span>{{ $invoice->customer?->name }}</span></div>
    <div class="line"></div>
    @foreach ($invoice->items as $it)
        <div>{{ $it->item_name }}</div>
        <div class="row">
            <span>{{ number_format((float) $it->qty, 0, ',', '.') }} x {{ Format::rupiah($it->unit_price) }}</span>
            <span>{{ Format::rupiah($it->subtotal) }}</span>
        </div>
    @endforeach
    <div class="line"></div>
    <div class="row"><strong>TOTAL:</strong><strong>{{ Format::rupiah($invoice->grand_total) }}</strong></div>
    <div class="row"><span>Alokasi DP:</span><span>-{{ Format::rupiah($invoice->dp_allocated_amount) }}</span></div>
    <div class="row"><span>Bayar Kasir:</span><span>-{{ Format::rupiah($invoice->paid_amount) }}</span></div>
    <div class="row"><strong>SISA:</strong><strong>{{ Format::rupiah($invoice->balance_due) }}</strong></div>
    <div class="line"></div>
    <div style="text-align:center;">Terima kasih atas kepercayaan Anda!</div>
</body>
</html>
