@php
    use App\Models\Sparepart;
    use App\Models\StockOpname;
    use App\Models\StockTransfer;
    use App\Support\Format;

    $initialTab = request()->query('tab', 'stocks');
    $canManageMaster = auth()->user()?->can('manage', Sparepart::class);
    $canMutate = $activeBranch && auth()->user()?->can('mutateInventory', [Sparepart::class, $activeBranch->id]);
@endphp
<x-layouts.app title="Suku Cadang & Inventori Cabang">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Suku Cadang & Stok']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Pusat Inventori, Suku Cadang & Mutasi Cabang</h1>
            <p class="text-sm text-slate-500">
                Pemisahan akurat Stok Fisik (`On Hand`), Direservasi WO (`Reserved`), dan Tersedia Bebas (`Available`)
                @if ($activeBranch) • Cabang Aktif: <strong>{{ $activeBranch->name }}</strong> @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($canMutate)
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'stock-in-modal')" class="bms-btn-secondary">+ Stok Masuk</button>
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'stock-out-modal')" class="bms-btn-secondary">- Stok Keluar</button>
            @endif
            @if ($canManageMaster)
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-sparepart-modal')" class="bms-btn-primary">+ Master Suku Cadang</button>
            @endif
        </div>
    </div>

    <!-- KPI Ringkasan Inventori -->
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Total Master SKU" :value="$summary['total_sku']" hint="Katalog suku cadang bengkel" tone="indigo" />
        <x-ui.stat-card label="Stok Menipis / Habis" :value="$summary['low_stock_count']" hint="Tersedia <= batas minimum" tone="amber" />
        <x-ui.stat-card label="Reservasi WO Aktif" :value="$summary['active_reservations']" hint="Dikunci untuk WO berjalan" tone="sky" />
        <x-ui.stat-card label="Transfer Dalam Perjalanan" :value="$summary['in_transit_transfers']" hint="Menunggu konfirmasi cabang tujuan" tone="emerald" />
    </div>

    <div x-data="{ tab: @js($initialTab) }" class="space-y-5">
        <div class="ios-segmented-bar flex overflow-x-auto rounded-2xl p-1.5 gap-1 text-xs font-semibold">
            @foreach ([
                'stocks' => 'Stok Cabang & Master SKU',
                'movements' => 'Kartu Stok (Immutable Ledger)',
                'opname' => 'Stock Opname',
                'transfers' => 'Transfer Antar Cabang',
            ] as $key => $label)
                <button
                    type="button"
                    x-on:click="tab = '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'bg-gradient-to-b from-blue-500 to-indigo-600 text-white shadow-[0_4px_14px_-2px_rgba(37,99,235,0.42),inset_0_1px_0_rgba(255,255,255,0.35)]' : 'text-slate-600 hover:bg-white/75 hover:text-slate-900'"
                    class="whitespace-nowrap rounded-xl px-4 py-2 transition-all cursor-pointer"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <!-- TAB 1: STOK CABANG -->
        <div x-show="tab === 'stocks'" class="space-y-4">
            <form method="GET" action="{{ route('inventory.index') }}" class="bms-card p-4 flex flex-wrap items-end gap-3">
                <div class="flex-1 min-w-[200px]">
                    <label class="bms-label">Cari SKU / Barcode / Nama Barang</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Contoh: OLI-5W30 / Kampas Rem..." class="bms-input">
                </div>
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 pb-2.5">
                    <input type="checkbox" name="low_stock" value="1" @checked(request()->boolean('low_stock')) class="rounded border-slate-300 text-blue-600">
                    <span>Hanya Stok Minimum</span>
                </label>
                <button type="submit" class="bms-btn-secondary">Filter Stok</button>
            </form>

            <div class="bms-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-white/70 text-xs">
                        <thead>
                            <tr>
                                <th class="bms-th">SKU & Nama Barang</th>
                                <th class="bms-th">Cabang / Rak</th>
                                <th class="bms-th">Harga Jual</th>
                                <th class="bms-th">Fisik (On Hand)</th>
                                <th class="bms-th">Reservasi WO</th>
                                <th class="bms-th">Tersedia Bebas</th>
                                <th class="bms-th">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/50">
                            @forelse ($inventories as $inv)
                                <tr class="hover:bg-white/45 transition-colors">
                                    <td class="bms-td">
                                        <div class="font-bold text-slate-900">{{ $inv->sparepart?->name }}</div>
                                        <div class="text-[11px] text-slate-500">SKU: {{ $inv->sparepart?->sku }} • {{ strtoupper($inv->sparepart?->unit ?? 'PCS') }}</div>
                                    </td>
                                    <td class="bms-td text-xs">
                                        <div class="font-medium text-slate-800">{{ $inv->branch?->name }}</div>
                                        <div class="text-slate-400">Rak: {{ $inv->rack_location ?: '-' }}</div>
                                    </td>
                                    <td class="bms-td font-semibold">{{ Format::rupiah($inv->sparepart?->selling_price ?? 0) }}</td>
                                    <td class="bms-td font-bold text-slate-900">{{ number_format((float) $inv->qty_on_hand, 2, ',', '.') }}</td>
                                    <td class="bms-td text-amber-700 font-semibold">{{ number_format((float) $inv->qty_reserved, 2, ',', '.') }}</td>
                                    <td class="bms-td font-bold text-emerald-700">{{ number_format($inv->availableQty(), 2, ',', '.') }}</td>
                                    <td class="bms-td">
                                        <x-ui.badge :variant="$inv->isLowStock() ? 'warning' : 'active'">
                                            {{ $inv->isLowStock() ? 'Stok Menipis' : 'Aman' }}
                                        </x-ui.badge>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="p-6"><x-ui.empty-state title="Belum ada saldo inventori tercatat pada cabang ini" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-white/70 px-6 py-4">{{ $inventories->links() }}</div>
            </div>
        </div>

        <!-- TAB 2: KARTU STOK (STOCK MOVEMENTS) -->
        <div x-show="tab === 'movements'" x-cloak class="bms-card overflow-hidden">
            <div class="border-b border-white/75 px-6 py-4">
                <h2 class="text-sm font-bold text-slate-900">Buku Besar Kartu Stok (Immutable Append-Only Ledger)</h2>
                <p class="text-xs text-slate-500">Seluruh mutasi fisik dan reservasi tercatat permanen beserta saldo sebelum & sesudah.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-white/70 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">No. Mutasi & Waktu</th>
                            <th class="bms-th">Tipe</th>
                            <th class="bms-th">Suku Cadang</th>
                            <th class="bms-th">Perubahan Fisik</th>
                            <th class="bms-th">Saldo Fisik Akhir</th>
                            <th class="bms-th">Perubahan Reservasi</th>
                            <th class="bms-th">Petugas & Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/50">
                        @forelse ($movements as $mov)
                            <tr>
                                <td class="bms-td">
                                    <div class="font-bold text-slate-900">{{ $mov->movement_number }}</div>
                                    <div class="text-[11px] text-slate-400">{{ Format::tanggalWaktu($mov->occurred_at) }}</div>
                                </td>
                                <td class="bms-td"><x-ui.badge variant="info">{{ $mov->movement_type }}</x-ui.badge></td>
                                <td class="bms-td font-medium">{{ $mov->sparepart?->sku }} — {{ $mov->sparepart?->name }}</td>
                                <td class="bms-td font-bold {{ (float) $mov->qty_change >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ (float) $mov->qty_change > 0 ? '+' : '' }}{{ number_format((float) $mov->qty_change, 2, ',', '.') }}
                                </td>
                                <td class="bms-td font-semibold">{{ number_format((float) $mov->qty_after, 2, ',', '.') }}</td>
                                <td class="bms-td text-amber-700">
                                    {{ (float) $mov->reserved_change > 0 ? '+' : '' }}{{ number_format((float) $mov->reserved_change, 2, ',', '.') }}
                                    (Akhir: {{ number_format((float) $mov->reserved_after, 2, ',', '.') }})
                                </td>
                                <td class="bms-td text-xs">
                                    <div class="font-medium text-slate-800">{{ $mov->performer?->name ?? 'Sistem' }}</div>
                                    <div class="text-slate-500">{{ $mov->notes }}</div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-6"><x-ui.empty-state title="Belum ada riwayat mutasi stok" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 3: STOCK OPNAME -->
        <div x-show="tab === 'opname'" x-cloak class="space-y-5">
            @if ($activeBranch && auth()->user()?->can('create', [StockOpname::class, $activeBranch->id]))
                <div class="bms-card p-6">
                    <h3 class="text-base font-semibold text-slate-900 mb-1">Input Perhitungan Fisik Stock Opname</h3>
                    <p class="text-xs text-slate-500 mb-4">Selisih stok hanya akan menyesuaikan sistem setelah disetujui oleh Manager / Owner.</p>
                    <form method="POST" action="{{ route('inventory.opnames.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                        @csrf
                        <div class="sm:col-span-2">
                            <label class="bms-label">Pilih Suku Cadang *</label>
                            <select name="sparepart_id" required class="bms-select">
                                @foreach ($spareparts as $sp)
                                    <option value="{{ $sp->id }}">{{ $sp->sku }} — {{ $sp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Kuantitas Fisik Aktual *</label>
                            <x-ui.number-input name="physical_qty" value="0" mode="decimal" :required="true" />
                        </div>
                        <button type="submit" class="bms-btn-primary">Ajukan Stock Opname</button>
                        <div class="sm:col-span-4">
                            <input type="text" name="notes" placeholder="Catatan pemeriksaan rak / alasan selisih..." class="bms-input !text-xs">
                        </div>
                    </form>
                </div>
            @endif

            <div class="bms-card p-6 space-y-3">
                <h3 class="text-sm font-bold text-slate-900">Daftar Dokumen Stock Opname</h3>
                @forelse ($opnames as $op)
                    <div class="rounded-2xl border border-white/85 bg-white/55 p-4 text-xs space-y-2 backdrop-blur-md">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-slate-900">{{ $op->opname_number }}</span> • {{ $op->branch?->name }} • Dihitung oleh {{ $op->counter?->name }}
                            </div>
                            <x-ui.badge :variant="$op->status === 'approved' ? 'active' : ($op->status === 'rejected' ? 'danger' : 'warning')">
                                {{ strtoupper($op->status) }}
                            </x-ui.badge>
                        </div>
                        @foreach ($op->items as $opIt)
                            <div class="text-slate-700">
                                {{ $opIt->sparepart?->sku }} — {{ $opIt->sparepart?->name }}:
                                Sistem <strong>{{ number_format((float) $opIt->system_qty, 2, ',', '.') }}</strong> →
                                Fisik <strong>{{ number_format((float) $opIt->physical_qty, 2, ',', '.') }}</strong>
                                (Selisih: <strong>{{ (float) $opIt->variance_qty > 0 ? '+' : '' }}{{ number_format((float) $opIt->variance_qty, 2, ',', '.') }}</strong>)
                            </div>
                        @endforeach

                        @if ($op->status === 'pending_approval' && auth()->user()?->can('approve', $op))
                            <div class="flex flex-wrap gap-2 pt-2 border-t border-slate-200/60">
                                <form method="POST" action="{{ route('inventory.opnames.decide', $op) }}">
                                    @csrf
                                    <input type="hidden" name="decision" value="approved">
                                    <button type="submit" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Setujui & Sesuaikan Stok</button>
                                </form>
                                <form method="POST" action="{{ route('inventory.opnames.decide', $op) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <input type="hidden" name="decision" value="rejected">
                                    <input type="text" name="notes" required placeholder="Alasan tolak..." class="bms-input !py-1 !text-xs !w-44">
                                    <button type="submit" class="bms-btn-danger !py-1.5 !px-3 !text-xs">Tolak</button>
                                </form>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Belum ada dokumen Stock Opname tercatat.</p>
                @endforelse
            </div>
        </div>

        <!-- TAB 4: TRANSFER ANTAR CABANG -->
        <div x-show="tab === 'transfers'" x-cloak class="space-y-5">
            @if ($activeBranch && auth()->user()?->can('dispatchFrom', [StockTransfer::class, $activeBranch->id]) && $allBranches->count() > 1)
                <div class="bms-card p-6">
                    <h3 class="text-base font-semibold text-slate-900 mb-1">Kirim Transfer Stok Antar Cabang</h3>
                    <p class="text-xs text-slate-500 mb-4">Barang yang dikirim dari <strong>{{ $activeBranch->name }}</strong> berstatus Dalam Perjalanan dan tidak dapat dipakai sebelum dikonfirmasi cabang tujuan.</p>
                    <form method="POST" action="{{ route('inventory.transfers.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                        @csrf
                        <div>
                            <label class="bms-label">Cabang Tujuan *</label>
                            <select name="to_branch_id" required class="bms-select">
                                @foreach ($allBranches->where('id', '!=', $activeBranch->id) as $br)
                                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Suku Cadang *</label>
                            <select name="sparepart_id" required class="bms-select">
                                @foreach ($spareparts as $sp)
                                    <option value="{{ $sp->id }}">{{ $sp->sku }} — {{ $sp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="bms-label">Jumlah Kirim *</label>
                            <x-ui.number-input name="qty_dispatched" value="1" mode="decimal" :required="true" />
                        </div>
                        <button type="submit" class="bms-btn-primary">Kirim Transfer</button>
                    </form>
                </div>
            @endif

            <div class="bms-card p-6 space-y-3">
                <h3 class="text-sm font-bold text-slate-900">Riwayat & Konfirmasi Penerimaan Transfer Cabang</h3>
                @forelse ($transfers as $trf)
                    <div class="rounded-2xl border border-white/85 bg-white/55 p-4 text-xs space-y-2 backdrop-blur-md">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-slate-900">{{ $trf->transfer_number }}</span> •
                                Dari <strong>{{ $trf->fromBranch?->name }}</strong> → Ke <strong>{{ $trf->toBranch?->name }}</strong>
                            </div>
                            <x-ui.badge :variant="$trf->status === 'received' ? 'active' : 'warning'">
                                {{ $trf->status === 'received' ? 'DITERIMA CABANG TUJUAN' : 'DALAM PERJALANAN (IN TRANSIT)' }}
                            </x-ui.badge>
                        </div>
                        @foreach ($trf->items as $tIt)
                            <div class="text-slate-700">
                                {{ $tIt->sparepart?->sku }} — {{ $tIt->sparepart?->name }}: Dikirim <strong>{{ number_format((float) $tIt->qty_dispatched, 2, ',', '.') }}</strong>
                            </div>
                        @endforeach

                        @if ($trf->status === 'in_transit' && auth()->user()?->can('receiveInto', $trf))
                            <form method="POST" action="{{ route('inventory.transfers.receive', $trf) }}" class="pt-2 border-t border-slate-200/60 flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="text" name="receive_notes" placeholder="Catatan penerimaan fisik cabang tujuan..." class="bms-input !py-1.5 !text-xs !w-64">
                                <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Konfirmasi Barang Diterima</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Belum ada transaksi transfer stok antar cabang.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Modal Master Suku Cadang Baru -->
    @if ($canManageMaster)
        <x-ui.modal name="create-sparepart-modal" title="Tambah Master Suku Cadang Baru" maxWidth="max-w-2xl">
            <form method="POST" action="{{ route('inventory.spareparts.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Kode SKU *</label>
                        <input type="text" name="sku" required class="bms-input" placeholder="OLI-5W30-4L">
                    </div>
                    <div>
                        <label class="bms-label">Barcode (Opsional)</label>
                        <input type="text" name="barcode" class="bms-input" placeholder="899000123456">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Nama Suku Cadang *</label>
                        <input type="text" name="name" required class="bms-input" placeholder="Oli Mesin Full Synthetic 5W-30 4L">
                    </div>
                    <div>
                        <label class="bms-label">Merek</label>
                        <input type="text" name="brand" class="bms-input" placeholder="Toyota Genuine / Shell">
                    </div>
                    <div>
                        <label class="bms-label">Satuan *</label>
                        <select name="unit" class="bms-select">
                            <option value="pcs">Pcs / Buah</option>
                            <option value="set">Set</option>
                            <option value="liter">Liter</option>
                            <option value="botol">Botol / Galon</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Harga Pokok / HPP Awal (Rp) *</label>
                        <x-ui.number-input name="cost_price" value="100000" mode="currency" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Harga Jual Standar (Rp) *</label>
                        <x-ui.number-input name="selling_price" value="150000" mode="currency" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Batas Stok Minimum</label>
                        <x-ui.number-input name="default_min_stock" value="5" mode="decimal" />
                    </div>
                    <div>
                        <label class="bms-label">Saldo Awal Cabang Aktif (Opsional)</label>
                        <x-ui.number-input name="qty" value="0" mode="decimal" />
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Suku Cadang</button>
                </div>
            </form>
        </x-ui.modal>
    @endif

    <!-- Modal Stok Masuk & Stok Keluar -->
    @if ($canMutate)
        <x-ui.modal name="stock-in-modal" title="Catat Penerimaan Stok Masuk Cabang">
            <form method="POST" action="{{ route('inventory.stock-in') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="bms-label">Pilih Suku Cadang *</label>
                    <select name="sparepart_id" required class="bms-select">
                        @foreach ($spareparts as $sp)
                            <option value="{{ $sp->id }}">{{ $sp->sku }} — {{ $sp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="bms-label">Jumlah Masuk *</label>
                        <x-ui.number-input name="qty" value="10" mode="decimal" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Harga Beli Satuan (Rp)</label>
                        <x-ui.number-input name="unit_cost" value="100000" mode="currency" />
                    </div>
                </div>
                <div>
                    <label class="bms-label">Lokasi Rak Gudang (Opsional)</label>
                    <input type="text" name="rack_location" class="bms-input" placeholder="RAK-A1">
                </div>
                <div>
                    <label class="bms-label">Catatan Penerimaan</label>
                    <input type="text" name="notes" class="bms-input" placeholder="Restock gudang / saldo awal...">
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="bms-btn-primary">Simpan Stok Masuk</button>
                </div>
            </form>
        </x-ui.modal>

        <x-ui.modal name="stock-out-modal" title="Catat Pengeluaran Stok Manual">
            <form method="POST" action="{{ route('inventory.stock-out') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="bms-label">Pilih Suku Cadang *</label>
                    <select name="sparepart_id" required class="bms-select">
                        @foreach ($spareparts as $sp)
                            <option value="{{ $sp->id }}">{{ $sp->sku }} — {{ $sp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="bms-label">Jumlah Keluar *</label>
                    <x-ui.number-input name="qty" value="1" mode="decimal" :required="true" />
                </div>
                <div>
                    <label class="bms-label">Alasan Pengeluaran *</label>
                    <input type="text" name="notes" required class="bms-input" placeholder="Contoh: Barang rusak / pemakaian internal...">
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="bms-btn-primary">Simpan Stok Keluar</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
