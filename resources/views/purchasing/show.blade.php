@php
    use App\Support\Format;
@endphp
<x-layouts.app :title="'PO: '.$purchaseOrder->po_number">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Pembelian (PO & GRN)', 'url' => route('purchasing.index')],
        ['label' => $purchaseOrder->po_number],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $purchaseOrder->po_number }}</h1>
                <x-ui.badge :variant="$purchaseOrder->status === 'received' ? 'active' : ($purchaseOrder->status === 'cancelled' ? 'danger' : 'info')">{{ strtoupper($purchaseOrder->status) }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                Pemasok: {{ $purchaseOrder->supplier?->name }} • Cabang Tujuan: {{ $purchaseOrder->branch?->name }} • Diskon: {{ Format::rupiah($purchaseOrder->discount_amount) }} • Total: {{ Format::rupiah($purchaseOrder->grand_total) }}
            </p>
        </div>

        @if (in_array($purchaseOrder->status, ['draft', 'submitted', 'approved', 'ordered'], true) && auth()->user()?->hasPermissionTo('purchasing.create'))
            <div class="flex flex-wrap gap-2">
                @if ($purchaseOrder->status === 'draft')
                    <form method="POST" action="{{ route('purchasing.orders.transition', $purchaseOrder) }}">
                        @csrf
                        <input type="hidden" name="status" value="submitted">
                        <button type="submit" class="bms-btn-secondary !text-xs">Ajukan PO</button>
                    </form>
                @endif
                @if (in_array($purchaseOrder->status, ['draft', 'submitted'], true))
                    <form method="POST" action="{{ route('purchasing.orders.transition', $purchaseOrder) }}">
                        @csrf
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="bms-btn-primary !text-xs">Setujui PO</button>
                    </form>
                @endif
                @if ($purchaseOrder->status === 'approved')
                    <form method="POST" action="{{ route('purchasing.orders.transition', $purchaseOrder) }}">
                        @csrf
                        <input type="hidden" name="status" value="ordered">
                        <button type="submit" class="bms-btn-primary !text-xs">Tandai Dikirim ke Pemasok</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('purchasing.orders.transition', $purchaseOrder) }}" class="flex items-center gap-1.5">
                    @csrf
                    <input type="hidden" name="status" value="cancelled">
                    <input type="text" name="reason" required placeholder="Alasan batal..." class="bms-input !py-1 !text-xs !w-40">
                    <button type="submit" class="bms-btn-danger !py-1.5 !px-3 !text-xs">Batalkan</button>
                </form>
            </div>
        @endif
    </div>

    @if (in_array($purchaseOrder->status, ['approved', 'ordered', 'partially_received'], true) && auth()->user()?->can('receive', $purchaseOrder))
        <div class="bms-card mb-6 p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-1">Catat Penerimaan Barang Gudang (Goods Receipt / GRN)</h2>
            <p class="text-xs text-slate-500 mb-4">Stok fisik cabang HANYA bertambah sebesar jumlah barang baik yang benar-benar diterima. Barang rusak/kurang dicatat terpisah untuk klaim ke pemasok.</p>

            <form method="POST" action="{{ route('purchasing.orders.receive', $purchaseOrder) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <input type="hidden" name="idempotency_key" value="WEB-GRN-{{ $purchaseOrder->uuid }}-{{ now()->timestamp }}">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="bms-label">Nomor Surat Jalan Pemasok</label>
                        <input type="text" name="delivery_note_number" placeholder="SJ-2026-0091" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Lampiran Surat Jalan / Foto (Opsional)</label>
                        <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="bms-input !py-1.5 !text-xs">
                    </div>
                    <div>
                        <label class="bms-label">Catatan Penerimaan Gudang</label>
                        <input type="text" name="notes" placeholder="Kondisi kemasan baik & sesuai" class="bms-input">
                    </div>
                </div>

                <div class="space-y-2">
                    @foreach ($purchaseOrder->items as $idx => $item)
                        @php $rem = $item->remainingQty(); @endphp
                        <div class="grid grid-cols-1 gap-3 rounded-2xl border border-white/85 bg-white/65 p-3.5 sm:grid-cols-12 items-end text-xs">
                            <div class="sm:col-span-4">
                                <input type="hidden" name="items[{{ $idx }}][purchase_order_item_id]" value="{{ $item->id }}">
                                <div class="font-bold text-slate-900">{{ $item->item_code_snapshot }} — {{ $item->item_name_snapshot }}</div>
                                <div class="text-slate-500">Pesan: {{ number_format((float) $item->qty_ordered, 2, ',', '.') }} • Diterima: {{ number_format((float) $item->qty_received, 2, ',', '.') }} • Sisa: <strong>{{ number_format($rem, 2, ',', '.') }}</strong></div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="bms-label">Qty Baik Diterima</label>
                                <x-ui.number-input name="items[{{ $idx }}][qty_received]" :value="$rem" mode="decimal" size="sm" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="bms-label">Qty Rusak</label>
                                <x-ui.number-input name="items[{{ $idx }}][qty_damaged]" value="0" mode="decimal" size="sm" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="bms-label">Qty Kurang</label>
                                <x-ui.number-input name="items[{{ $idx }}][qty_short]" value="0" mode="decimal" size="sm" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="bms-label">Harga Beli (HPP)</label>
                                <x-ui.number-input name="items[{{ $idx }}][unit_cost]" :value="$item->unit_cost" mode="currency" size="sm" />
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="bms-btn-primary">Konfirmasi Penerimaan Barang (GRN)</button>
                </div>
            </form>
        </div>
    @endif

    <div class="bms-card p-6 space-y-4">
        <h2 class="text-base font-semibold text-slate-900">Riwayat Dokumen Penerimaan Barang (GRN) & Koreksi Retur</h2>
        @forelse ($purchaseOrder->goodsReceipts as $grn)
            <div class="rounded-2xl border border-white/85 bg-white/65 p-4 text-xs space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-900">{{ $grn->grn_number }}</span>
                        @if ($grn->delivery_note_number)
                            <span class="text-slate-500">• Surat Jalan: {{ $grn->delivery_note_number }}</span>
                        @endif
                        @if ($grn->attachmentFile)
                            <a href="{{ route('tenant.files.stream', $grn->attachmentFile->uuid) }}" target="_blank" class="text-blue-600 underline font-semibold">Lihat Lampiran</a>
                        @endif
                    </div>
                    <span class="text-slate-500">Diterima oleh {{ $grn->receiver?->name ?? '-' }} pada {{ Format::tanggal($grn->received_date) }}</span>
                </div>
                @foreach ($grn->items as $gItem)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white/80 px-3 py-2">
                        <div>
                            <span class="font-semibold text-slate-900">{{ $gItem->sparepart?->sku }} — {{ $gItem->sparepart?->name }}</span>
                            <span class="ml-2 text-emerald-700 font-semibold">+{{ number_format((float) $gItem->qty_received, 2, ',', '.') }} baik</span>
                            @if ((float) $gItem->qty_damaged > 0)
                                <span class="ml-2 text-rose-700">({{ number_format((float) $gItem->qty_damaged, 2, ',', '.') }} rusak)</span>
                            @endif
                            @if ((float) $gItem->qty_short > 0)
                                <span class="ml-2 text-amber-700">({{ number_format((float) $gItem->qty_short, 2, ',', '.') }} kurang)</span>
                            @endif
                            @if ((float) $gItem->qty_returned_to_supplier > 0)
                                <span class="ml-2 text-slate-600">(Diretur: {{ number_format((float) $gItem->qty_returned_to_supplier, 2, ',', '.') }})</span>
                            @endif
                        </div>
                        <span class="font-semibold text-slate-700">@ {{ Format::rupiah($gItem->unit_cost) }}</span>
                    </div>
                @endforeach
            </div>
        @empty
            <x-ui.empty-state title="Belum ada penerimaan barang (GRN)" description="Catat penerimaan barang saat kiriman pemasok tiba di gudang cabang." />
        @endforelse
    </div>
</x-layouts.app>
