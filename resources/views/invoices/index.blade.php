@php
    use App\Enums\InvoiceStatus;
    use App\Support\Format;
@endphp
<x-layouts.app title="Invoice & Kasir Pembayaran">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Invoice & Kasir']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tagihan Invoice, Alokasi DP & Pembayaran Kasir</h1>
            <p class="text-sm text-slate-500">Kelola tagihan resmi Work Order, alokasi uang muka booking, pembayaran bertahap, tempo Manager, serta cetak A4 & struk termal.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('invoices.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label class="bms-label">Cari Nomor Invoice / Plat / Pelanggan</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="INV-... / B 1234 ABC / Nama..." class="bms-input">
        </div>
        <div class="w-52">
            <label class="bms-label">Status Tagihan</label>
            <select name="status" class="bms-select">
                <option value="">Semua Status</option>
                @foreach (InvoiceStatus::cases() as $st)
                    <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ $st->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="bms-btn-secondary">Filter</button>
    </form>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-white/70 text-xs">
                <thead>
                    <tr>
                        <th class="bms-th">No. Invoice & WO</th>
                        <th class="bms-th">Pelanggan & Kendaraan</th>
                        <th class="bms-th">Total Tagihan</th>
                        <th class="bms-th">Alokasi DP</th>
                        <th class="bms-th">Dibayar</th>
                        <th class="bms-th">Sisa Piutang</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/50">
                    @forelse ($invoices as $inv)
                        <tr class="hover:bg-white/45 transition-colors">
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $inv->invoice_number }}</div>
                                <div class="text-[11px] text-slate-500">WO: {{ $inv->workOrder?->wo_number }}</div>
                            </td>
                            <td class="bms-td">
                                <div class="font-semibold text-slate-900">{{ $inv->customer?->name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $inv->vehicle?->plate_number }} • {{ $inv->branch?->name }}</div>
                            </td>
                            <td class="bms-td font-bold text-slate-900">{{ Format::rupiah($inv->grand_total) }}</td>
                            <td class="bms-td text-blue-700 font-medium">{{ Format::rupiah($inv->dp_allocated_amount) }}</td>
                            <td class="bms-td text-emerald-700 font-semibold">{{ Format::rupiah($inv->paid_amount) }}</td>
                            <td class="bms-td font-bold {{ (float) $inv->balance_due > 0 ? 'text-rose-700' : 'text-slate-500' }}">{{ Format::rupiah($inv->balance_due) }}</td>
                            <td class="bms-td"><x-ui.badge :variant="$inv->statusEnum()->badgeVariant()">{{ $inv->statusEnum()->label() }}</x-ui.badge></td>
                            <td class="bms-td text-right">
                                <a href="{{ route('invoices.show', $inv) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Buka Kasir</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-6"><x-ui.empty-state title="Belum ada dokumen invoice yang diterbitkan" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-white/70 px-6 py-4">{{ $invoices->links() }}</div>
    </div>
</x-layouts.app>
