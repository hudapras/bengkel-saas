@php
    use App\Support\Format;
    $daily = $report['daily_summary'];
    $rev = $report['revenue_summary'];
    $dp = $report['dp_reconciliation'];
    $pay = $report['payment_and_receivables'];
    $inv = $report['inventory_summary'];
@endphp
<x-layouts.app title="Laporan Operasional & Keuangan">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Laporan Operasional & Keuangan Cabang</h1>
            <p class="mt-1 text-sm text-slate-500">Seluruh metrik dihitung langsung dari transaksi sah bengkel Anda (terisolasi penuh per tenant & hak akses cabang).</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('reports.export', array_merge(request()->only(['branch_id', 'date_from', 'date_to', 'sparepart_id', 'mechanic_id']), ['report_type' => 'sparepart_gross_profit', 'format' => 'xlsx'])) }}" class="bms-btn-primary !text-xs">
                Ekspor Laba Kotor (.xlsx)
            </a>
            <a href="{{ route('reports.export', array_merge(request()->only(['branch_id', 'date_from', 'date_to', 'sparepart_id', 'mechanic_id']), ['report_type' => 'stock_valuation', 'format' => 'xlsx'])) }}" class="bms-btn-secondary !text-xs">
                Ekspor Nilai Stok (.xlsx)
            </a>
            <a href="{{ route('reports.export', array_merge(request()->only(['branch_id', 'date_from', 'date_to', 'sparepart_id', 'mechanic_id']), ['report_type' => 'mechanic_productivity', 'format' => 'pdf'])) }}" class="bms-btn-secondary !text-xs">
                Ekspor Produktivitas (.pdf)
            </a>
            <a href="{{ route('reports.export', request()->only(['branch_id', 'date_from', 'date_to'])) }}" class="bms-btn-secondary !text-xs">
                Ringkasan (.csv)
            </a>
        </div>
    </div>

    <!-- Filter Bar (iOS Liquid Glass) -->
    <form method="GET" action="{{ route('reports.index') }}" class="bms-card mb-6 grid grid-cols-1 gap-4 p-5 sm:grid-cols-4 items-end">
        <div>
            <label class="bms-label">Filter Cabang</label>
            <select name="branch_id" class="bms-select">
                @if (auth()->user()?->isOwner())
                    <option value="">Seluruh Cabang Bengkel</option>
                @endif
                @foreach ($branches as $br)
                    <option value="{{ $br->id }}" @selected((string) request('branch_id') === (string) $br->id)>{{ $br->name }} ({{ $br->branch_code }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="bms-label">Dari Tanggal</label>
            <input type="date" name="date_from" value="{{ $report['period']['date_from'] }}" class="bms-input">
        </div>
        <div>
            <label class="bms-label">Sampai Tanggal</label>
            <input type="date" name="date_to" value="{{ $report['period']['date_to'] }}" class="bms-input">
        </div>
        <button type="submit" class="bms-btn-primary">Terapkan Filter Periode</button>
    </form>

    <!-- 1. Ringkasan Penjualan Invoice Sah & Margin Kotor Suku Cadang -->
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Total Penjualan (Invoice Sah)" :value="Format::rupiah($rev['total_invoiced_sales'])" :subtext="$rev['invoices_count'].' invoice non-void'" />
        <x-ui.stat-card label="Pendapatan Jasa Servis" :value="Format::rupiah($rev['service_revenue'])" subtext="Murni jasa pengerjaan" />
        <x-ui.stat-card label="Laba Kotor Suku Cadang" :value="Format::rupiah($rev['sparepart_gross_profit'])" :subtext="'HPP Snapshot: '.Format::rupiah($rev['sparepart_cogs_snapshot'])" />
        <x-ui.stat-card label="Saldo Piutang Berjalan" :value="Format::rupiah($pay['active_receivables_total'])" subtext="Tagihan belum lunas / tempo" />
    </div>

    <div class="mb-6 rounded-2xl border border-blue-200/80 bg-blue-50/75 px-4 py-3 text-xs text-blue-900 backdrop-blur-md">
        <strong>Catatan Akuntansi Operasional:</strong> {{ $rev['gross_profit_disclaimer'] }} Uang Muka (DP) booking yang belum memiliki Invoice resmi dicatat sebagai <strong>Kewajiban Uang Titipan DP</strong> dan tidak dihitung sebagai penjualan.
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 mb-6">
        <!-- 2. Rekonsiliasi Uang Muka (DP) & Penerimaan Kasir -->
        <div class="bms-card p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-900">Rekonsiliasi DP & Penerimaan Metode Bayar</h2>
            <div class="grid grid-cols-2 gap-3 text-xs">
                <div class="rounded-2xl border border-white bg-white/65 p-3.5">
                    <div class="text-slate-500">DP Diterima Periode Ini</div>
                    <div class="mt-1 text-sm font-bold text-slate-900">{{ Format::rupiah($dp['dp_received_in_period']) }}</div>
                </div>
                <div class="rounded-2xl border border-white bg-white/65 p-3.5">
                    <div class="text-slate-500">DP Dialokasikan ke Invoice</div>
                    <div class="mt-1 text-sm font-bold text-emerald-700">{{ Format::rupiah($dp['dp_allocated_in_period']) }}</div>
                </div>
                <div class="rounded-2xl border border-white bg-white/65 p-3.5">
                    <div class="text-slate-500">Kewajiban DP Belum Dialokasikan</div>
                    <div class="mt-1 text-sm font-bold text-amber-700">{{ Format::rupiah($dp['dp_unallocated_liability_balance']) }}</div>
                </div>
                <div class="rounded-2xl border border-white bg-white/65 p-3.5">
                    <div class="text-slate-500">Refund DP Periode Ini</div>
                    <div class="mt-1 text-sm font-bold text-rose-700">{{ Format::rupiah($dp['dp_refunded_in_period']) }}</div>
                </div>
            </div>

            <div class="pt-2 border-t border-slate-200/60 space-y-2 text-xs">
                <div class="font-semibold text-slate-800">Penerimaan Kasir Bersih per Metode Pembayaran:</div>
                @foreach ([
                    'cash' => 'Tunai (Cash)',
                    'manual_transfer' => 'Transfer Bank Terverifikasi',
                    'qris' => 'QRIS',
                    'edc_card' => 'Kartu Debit / Kredit (EDC)',
                ] as $mKey => $mLabel)
                    <div class="flex items-center justify-between rounded-xl bg-white/60 px-3 py-2">
                        <span>{{ $mLabel }}</span>
                        <span class="font-bold text-slate-900">{{ Format::rupiah($pay['net_collected_by_method'][$mKey] ?? 0) }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- 3. Ringkasan Aktivitas Operasional & Status Work Order -->
        <div class="bms-card p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-900">Volume Operasional & Distribusi Status WO</h2>
            <div class="grid grid-cols-3 gap-3 text-xs">
                <div class="rounded-2xl border border-white bg-white/65 p-3">
                    <div class="text-slate-500">Booking Masuk</div>
                    <div class="mt-1 text-base font-bold text-slate-900">{{ $daily['bookings_total'] }}</div>
                </div>
                <div class="rounded-2xl border border-white bg-white/65 p-3">
                    <div class="text-slate-500">WO Dibuka / Selesai</div>
                    <div class="mt-1 text-base font-bold text-blue-700">{{ $daily['work_orders_created'] }} / {{ $daily['work_orders_completed'] }}</div>
                </div>
                <div class="rounded-2xl border border-white bg-white/65 p-3">
                    <div class="text-slate-500">QC Lulus / Rework</div>
                    <div class="mt-1 text-base font-bold text-emerald-700">{{ $daily['qc_passed'] }} / {{ $daily['qc_rework'] }}</div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2 text-xs pt-1">
                @foreach ($report['work_order_status_breakdown'] as $stRow)
                    <div class="flex items-center justify-between rounded-xl border border-white/80 bg-white/60 px-3 py-2">
                        <span class="text-slate-700">{{ $stRow['label'] }}</span>
                        <span class="font-bold text-slate-900">{{ $stRow['count'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- 4. Produktivitas Mekanik -->
        <div class="bms-card p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-900">Kinerja & Durasi Kerja Mekanik</h2>
            <div class="overflow-x-auto rounded-2xl border border-white/80">
                <table class="min-w-full divide-y divide-white/70 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">Nama Mekanik</th>
                            <th class="bms-th">Tugas</th>
                            <th class="bms-th">Selesai</th>
                            <th class="bms-th">Durasi Aktual</th>
                            <th class="bms-th">Temuan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/50">
                        @forelse ($report['mechanic_performance'] as $mp)
                            <tr>
                                <td class="bms-td font-semibold text-slate-900">{{ $mp['mechanic_name'] }}</td>
                                <td class="bms-td">{{ $mp['assigned_tasks'] }}</td>
                                <td class="bms-td text-emerald-700 font-bold">{{ $mp['completed_tasks'] }}</td>
                                <td class="bms-td">{{ number_format($mp['total_duration_minutes'], 0, ',', '.') }} menit</td>
                                <td class="bms-td">{{ $mp['additional_findings_count'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-slate-500">Belum ada data penugasan mekanik pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 5. Kesehatan Stok & Peringatan Stok Minimum -->
        <div class="bms-card p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Nilai Persediaan & Peringatan Stok Minimum</h2>
                <span class="text-xs font-semibold text-slate-600">Nilai Aset HPP: {{ Format::rupiah($inv['inventory_valuation_cost']) }}</span>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-white/80">
                <table class="min-w-full divide-y divide-white/70 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">Cabang</th>
                            <th class="bms-th">SKU & Nama</th>
                            <th class="bms-th">Stok Fisik</th>
                            <th class="bms-th">Batas Min.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/50">
                        @forelse ($inv['low_stock_items'] as $low)
                            <tr>
                                <td class="bms-td">{{ $low['branch_name'] }}</td>
                                <td class="bms-td font-semibold text-slate-900">{{ $low['sku'] }} — {{ $low['sparepart_name'] }}</td>
                                <td class="bms-td font-bold text-rose-700">{{ number_format($low['qty_on_hand'], 2, ',', '.') }} {{ $low['unit'] }}</td>
                                <td class="bms-td">{{ number_format($low['min_stock'], 2, ',', '.') }} {{ $low['unit'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-emerald-700 font-medium">Seluruh stok suku cadang cabang berada di atas batas minimum aman.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.app>
