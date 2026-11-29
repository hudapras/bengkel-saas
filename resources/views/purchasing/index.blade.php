@php
    use App\Support\Format;
    $preselectedBranchId = request('branch_id');
    $preselectedSparepartId = request('sparepart_id');
    $preselectedQty = request('suggested_qty', 10);
@endphp
<x-layouts.app title="Pembelian Suku Cadang (PO & GRN)">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Manajemen Pembelian Barang (PO, GRN & Peringatan Stok Minimum)</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola master pemasok, pesanan pembelian (Draft s.d. Selesai), penerimaan barang bertahap/penuh, dan pantauan stok kritis per cabang.</p>
        </div>
        <form method="POST" action="{{ route('purchasing.low-stock.notify') }}">
            @csrf
            <button type="submit" class="bms-btn-secondary !text-xs">Kirim Notifikasi Stok Kritis ke Gudang</button>
        </form>
    </div>

    <!-- Peringatan Stok Minimum per Cabang (Section 3.4: Tidak membuat PO otomatis tanpa persetujuan) -->
    @if (($lowStockAlerts['total_alerts'] ?? 0) > 0)
        <div class="bms-card mb-6 border-amber-200/90 bg-amber-50/75 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-amber-950">Peringatan Stok di Bawah Minimum ({{ $lowStockAlerts['total_alerts'] }} Item • {{ $lowStockAlerts['critical_count'] }} Kritis/Habis)</h2>
                    <p class="text-xs text-amber-800">Klik tombol <strong>Buat PO</strong> untuk mengisi formulir pesanan pembelian (sistem tidak membuat PO otomatis tanpa persetujuan Anda).</p>
                </div>
                <form method="GET" action="{{ route('purchasing.index') }}" class="flex items-center gap-2">
                    <select name="alert_branch_id" onchange="this.form.submit()" class="bms-select !py-1.5 !text-xs">
                        <option value="">Semua Cabang Diizinkan</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected((string) request('alert_branch_id') === (string) $br->id)>{{ $br->branch_code }} — {{ $br->name }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="grid grid-cols-1 gap-2.5 md:grid-cols-2 lg:grid-cols-3">
                @foreach (array_slice($lowStockAlerts['items'], 0, 6) as $alert)
                    <div class="flex items-center justify-between gap-3 rounded-2xl border border-white/90 bg-white/85 px-3.5 py-2.5 text-xs">
                        <div>
                            <div class="font-bold text-slate-900">{{ $alert['sku'] }} — {{ $alert['sparepart_name'] }}</div>
                            <div class="text-[11px] text-slate-500">{{ $alert['branch_name'] }} • Tersedia: <strong>{{ $alert['qty_available'] }}</strong> / Min: {{ $alert['min_stock'] }} {{ $alert['unit'] }}</div>
                        </div>
                        <div class="flex flex-col items-end gap-1">
                            <x-ui.badge :variant="$alert['severity'] === 'critical' ? 'danger' : 'warning'">{{ $alert['severity_label'] }}</x-ui.badge>
                            <a href="{{ $alert['create_po_url'] }}" class="text-[11px] font-bold text-blue-600 hover:underline">+ Buat PO →</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if (auth()->user()?->hasPermissionTo('purchasing.create'))
        <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
            <!-- Form Tambah Pemasok -->
            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-4">Daftarkan Pemasok (Supplier) Baru</h2>
                <form method="POST" action="{{ route('purchasing.suppliers.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @csrf
                    <div class="sm:col-span-2">
                        <label class="bms-label">Nama Perusahaan Pemasok *</label>
                        <input type="text" name="name" required placeholder="PT Astra Otoparts Distribusi" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Kontak PIC</label>
                        <input type="text" name="contact_person" placeholder="Bpk. Wahyu" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Telepon</label>
                        <input type="text" name="phone" placeholder="021-889977" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Email</label>
                        <input type="email" name="email" placeholder="sales@pemasok.co.id" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Termin Pembayaran (Hari)</label>
                        <x-ui.number-input name="payment_term_days" value="30" mode="integer" suffix="hari" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Alamat & Catatan Pemasok</label>
                        <input type="text" name="address" placeholder="Alamat gudang / catatan pengiriman" class="bms-input">
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="bms-btn-secondary">+ Simpan Pemasok</button>
                    </div>
                </form>
            </div>

            <!-- Form Buat Purchase Order -->
            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-4">Buat Pesanan Pembelian (Purchase Order)</h2>
                <form method="POST" action="{{ route('purchasing.orders.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @csrf
                    <div>
                        <label class="bms-label">Pilih Pemasok Aktif *</label>
                        <select name="supplier_id" required class="bms-select">
                            @foreach ($activeSuppliers as $sup)
                                <option value="{{ $sup->id }}">{{ $sup->code }} — {{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Cabang Penerima *</label>
                        <select name="branch_id" class="bms-select">
                            @foreach ($branches as $br)
                                <option value="{{ $br->id }}" @selected((string) $preselectedBranchId === (string) $br->id)>{{ $br->branch_code }} — {{ $br->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Pilih Suku Cadang *</label>
                        <select name="sparepart_id" required class="bms-select">
                            @foreach ($spareparts as $sp)
                                <option value="{{ $sp->id }}" @selected((string) $preselectedSparepartId === (string) $sp->id)>{{ $sp->sku }} — {{ $sp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Kuantitas Pesan *</label>
                        <x-ui.number-input name="qty_ordered" :value="$preselectedQty" mode="decimal" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Harga Beli Satuan (HPP)</label>
                        <x-ui.number-input name="unit_cost" value="300000" mode="currency" />
                    </div>
                    <div>
                        <label class="bms-label">Diskon PO (Rp)</label>
                        <x-ui.number-input name="discount_amount" value="0" mode="currency" />
                    </div>
                    <div>
                        <label class="bms-label">Status Awal PO</label>
                        <select name="status" class="bms-select">
                            <option value="ordered">Langsung Dipesan (Ordered)</option>
                            <option value="draft">Simpan Draft</option>
                            <option value="submitted">Ajukan Persetujuan (Submitted)</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="bms-btn-primary">Simpan Purchase Order</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-white/70 text-xs">
                <thead>
                    <tr>
                        <th class="bms-th">Nomor PO & Tanggal</th>
                        <th class="bms-th">Cabang</th>
                        <th class="bms-th">Pemasok</th>
                        <th class="bms-th">Grand Total</th>
                        <th class="bms-th">Status PO</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/50">
                    @forelse ($purchaseOrders as $po)
                        <tr>
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $po->po_number }}</div>
                                <div class="text-[11px] text-slate-500">{{ Format::tanggal($po->order_date) }}</div>
                            </td>
                            <td class="bms-td">{{ $po->branch?->name ?? '-' }}</td>
                            <td class="bms-td font-medium text-slate-800">{{ $po->supplier?->name ?? '-' }}</td>
                            <td class="bms-td font-bold text-slate-900">{{ Format::rupiah($po->grand_total) }}</td>
                            <td class="bms-td">
                                <x-ui.badge :variant="$po->status === 'received' ? 'active' : ($po->status === 'cancelled' ? 'danger' : ($po->status === 'partially_received' ? 'warning' : 'info'))">
                                    {{ strtoupper($po->status) }}
                                </x-ui.badge>
                            </td>
                            <td class="bms-td text-right">
                                <a href="{{ route('purchasing.show', $po) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail & Penerimaan →</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8"><x-ui.empty-state title="Belum ada Purchase Order" description="Daftarkan pemasok dan buat pesanan pembelian untuk mengisi ulang stok gudang cabang." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($purchaseOrders->hasPages())
            <div class="border-t border-white/70 p-4">{{ $purchaseOrders->links() }}</div>
        @endif
    </div>
</x-layouts.app>
