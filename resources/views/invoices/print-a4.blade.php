@php use App\Support\Format; @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }} — {{ $invoice->tenant?->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
    </style>
</head>
<body class="bg-slate-100 p-6 font-sans text-slate-900">
    <div class="mx-auto max-w-4xl rounded-2xl bg-white p-8 shadow-sm">
        <div class="no-print mb-6 flex justify-end gap-2">
            <button onclick="window.print()" class="bms-btn-primary">Cetak Invoice (A4)</button>
        </div>

        <div class="flex items-start justify-between border-b border-slate-200 pb-6">
            <div>
                <h1 class="text-xl font-extrabold text-slate-900">{{ $invoice->tenant?->business_name ?: $invoice->tenant?->name }}</h1>
                <p class="text-xs text-slate-600">{{ $invoice->branch?->name }} • {{ $invoice->branch?->address }}</p>
                @if ($invoice->tenant?->npwp)
                    <p class="text-xs text-slate-500">NPWP: {{ $invoice->tenant->npwp }}</p>
                @endif
            </div>
            <div class="text-right">
                <div class="text-lg font-bold text-blue-700">INVOICE SERVIS</div>
                <div class="text-sm font-bold">{{ $invoice->invoice_number }}</div>
                <div class="text-xs text-slate-500">Tanggal: {{ Format::tanggal($invoice->issued_at) }}</div>
                <div class="text-xs font-semibold uppercase">{{ $invoice->statusEnum()->label() }}</div>
            </div>
        </div>

        <div class="my-5 grid grid-cols-2 gap-4 text-xs">
            <div>
                <div class="font-bold text-slate-700">Ditagihkan Kepada:</div>
                <div class="font-semibold text-slate-900">{{ $invoice->customer?->name }}</div>
                <div>Telp: {{ $invoice->customer?->phone }}</div>
            </div>
            <div class="text-right">
                <div class="font-bold text-slate-700">Kendaraan & Work Order:</div>
                <div class="font-semibold text-slate-900">{{ $invoice->vehicle?->plate_number }} — {{ $invoice->vehicle?->brand }} {{ $invoice->vehicle?->model }}</div>
                <div>No. WO: {{ $invoice->workOrder?->wo_number }}</div>
            </div>
        </div>

        <table class="min-w-full divide-y divide-slate-200 text-xs border border-slate-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-3 py-2 text-left font-bold">Deskripsi Jasa / Suku Cadang</th>
                    <th class="px-3 py-2 text-right font-bold">Qty</th>
                    <th class="px-3 py-2 text-right font-bold">Harga Satuan</th>
                    <th class="px-3 py-2 text-right font-bold">PPN</th>
                    <th class="px-3 py-2 text-right font-bold">Subtotal</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($invoice->items as $it)
                    <tr>
                        <td class="px-3 py-2">{{ $it->item_name }}</td>
                        <td class="px-3 py-2 text-right">{{ number_format((float) $it->qty, 2, ',', '.') }}</td>
                        <td class="px-3 py-2 text-right">{{ Format::rupiah($it->unit_price) }}</td>
                        <td class="px-3 py-2 text-right">{{ Format::rupiah($it->tax_amount) }}</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ Format::rupiah($it->subtotal) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-5 ml-auto w-72 space-y-1.5 text-xs">
            <div class="flex justify-between"><span>Grand Total:</span><strong>{{ Format::rupiah($invoice->grand_total) }}</strong></div>
            <div class="flex justify-between"><span>Alokasi DP Booking:</span><span>- {{ Format::rupiah($invoice->dp_allocated_amount) }}</span></div>
            <div class="flex justify-between"><span>Telah Dibayar:</span><span>- {{ Format::rupiah($invoice->paid_amount) }}</span></div>
            <div class="flex justify-between border-t border-slate-300 pt-1.5 text-sm font-bold">
                <span>Sisa Tagihan:</span><span>{{ Format::rupiah($invoice->balance_due) }}</span>
            </div>
        </div>
    </div>
</body>
</html>
