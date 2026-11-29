@php
    use App\Support\Format;
@endphp
<x-layouts.app :title="'Armada: '.$fleetCompany->name">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Perusahaan Armada', 'url' => route('fleet-companies.index')],
        ['label' => $fleetCompany->name],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $fleetCompany->name }}</h1>
                <x-ui.badge :variant="$fleetCompany->status === 'active' ? 'active' : 'neutral'">{{ $fleetCompany->code }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                PIC: {{ $fleetCompany->pic_name ?? '-' }} • Kontak: {{ $fleetCompany->phone ?? '-' }} • Termin Kredit: {{ $fleetCompany->payment_term_days }} hari
            </p>
        </div>

        <!-- Filter Divisi & Periode Monthly Statement -->
        <form method="GET" action="{{ route('fleet-companies.show', $fleetCompany) }}" class="flex flex-wrap items-end gap-2">
            <div>
                <label class="bms-label">Filter Divisi</label>
                <select name="fleet_division_id" class="bms-select !py-1.5 !text-xs">
                    <option value="">Seluruh Divisi</option>
                    @foreach ($fleetCompany->divisions as $div)
                        <option value="{{ $div->id }}" @selected($effectiveDivisionId === $div->id)>{{ $div->code }} — {{ $div->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="bms-label">Periode Tagihan (YYYY-MM)</label>
                <input type="month" name="period_ym" value="{{ $periodYm }}" class="bms-input !py-1.5 !text-xs">
            </div>
            <button type="submit" class="bms-btn-secondary !py-1.5 !px-3.5 !text-xs">Terapkan Filter</button>
        </form>
    </div>

    <!-- Ringkasan Tagihan Gabungan Armada -->
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Total Tagihan Armada" :value="Format::rupiah($summary['total_invoiced'])" :subtext="$summary['invoices_count'].' invoice sah'" />
        <x-ui.stat-card label="Telah Dibayar / DP" :value="Format::rupiah($summary['total_settled'])" subtext="Akumulasi pelunasan" />
        <x-ui.stat-card label="Piutang Armada Berjalan" :value="Format::rupiah($summary['outstanding_receivables'])" subtext="Sisa kewajiban berjalan" />
        <x-ui.stat-card label="Sisa Plafon Kredit" :value="$summary['remaining_credit_limit'] !== null ? Format::rupiah($summary['remaining_credit_limit']) : 'Tidak Dibatasi'" :subtext="$fleetCompany->approval_limit_amount !== null ? 'Max Approval: '.Format::rupiah($fleetCompany->approval_limit_amount) : 'Max Approval: Multi-Tier / Bebas'" />
    </div>

    @can('update', $fleetCompany)
        <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
            <!-- Phase 4C: Master Divisi Armada -->
            <div class="bms-card p-6 space-y-4">
                <h2 class="text-base font-semibold text-slate-900">Struktur Divisi / Cabang Perusahaan Armada</h2>
                <form method="POST" action="{{ route('fleet-companies.divisions.store', $fleetCompany) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-3 items-end">
                    @csrf
                    <div>
                        <label class="bms-label">Kode Divisi</label>
                        <input type="text" name="code" placeholder="DIV-LOG" class="bms-input !py-1.5 !text-xs">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Nama Divisi *</label>
                        <input type="text" name="name" required placeholder="Divisi Logistik & Distribusi" class="bms-input !py-1.5 !text-xs">
                    </div>
                    <div class="sm:col-span-3 flex justify-end">
                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">+ Simpan Divisi</button>
                    </div>
                </form>

                <div class="space-y-1.5 text-xs pt-2 border-t border-slate-200/60">
                    @forelse ($fleetCompany->divisions as $div)
                        <div class="flex items-center justify-between rounded-xl bg-white/65 px-3 py-2">
                            <span class="font-semibold text-slate-900">{{ $div->code }} — {{ $div->name }}</span>
                            <x-ui.badge :variant="$div->is_active ? 'active' : 'neutral'">{{ $div->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                        </div>
                    @empty
                        <p class="text-slate-500">Belum ada divisi khusus pada perusahaan armada ini.</p>
                    @endforelse
                </div>
            </div>

            <!-- Phase 4C: Multi-Tier Approval Configuration -->
            <div class="bms-card p-6 space-y-4">
                <h2 class="text-base font-semibold text-slate-900">Konfigurasi Multi-Tier Approval Estimasi</h2>
                <form method="POST" action="{{ route('fleet-companies.approval-tiers.store', $fleetCompany) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 items-end">
                    @csrf
                    <div>
                        <label class="bms-label">Level Tahap (1–5) *</label>
                        <x-ui.number-input name="tier_level" :value="1" mode="integer" :min="1" :max="5" size="sm" />
                    </div>
                    <div>
                        <label class="bms-label">Nama Level *</label>
                        <input type="text" name="tier_name" required placeholder="Supervisor Operasional" class="bms-input !py-1.5 !text-xs">
                    </div>
                    <div>
                        <label class="bms-label">Nominal Minimum *</label>
                        <x-ui.number-input name="min_amount" :value="0" mode="currency" size="sm" />
                    </div>
                    <div>
                        <label class="bms-label">Plafon Maksimum Level</label>
                        <x-ui.number-input name="max_amount" :value="2500000" mode="currency" size="sm" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Pejabat Penyetuju Spesifik (Opsional)</label>
                        <select name="approver_user_id" class="bms-select !py-1.5 !text-xs">
                            <option value="">Siapa saja PIC berwenang pada level ini</option>
                            @foreach ($fleetUsersPool as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Simpan Level Persetujuan</button>
                    </div>
                </form>

                <div class="space-y-1.5 text-xs pt-2 border-t border-slate-200/60">
                    @forelse ($fleetCompany->approvalTiers as $tier)
                        <div class="flex items-center justify-between rounded-xl bg-white/65 px-3 py-2">
                            <div>
                                <span class="font-bold text-slate-900">Tahap {{ $tier->tier_level }}: {{ $tier->tier_name }}</span>
                                <div class="text-[11px] text-slate-500">
                                    Min {{ Format::rupiah($tier->min_amount) }} — {{ $tier->max_amount !== null ? 'Max '.Format::rupiah($tier->max_amount) : 'Tanpa Batas Atas' }}
                                    @if ($tier->approver)
                                        • Pejabat: {{ $tier->approver->name }}
                                    @endif
                                </div>
                            </div>
                            <x-ui.badge :variant="$tier->is_active ? 'info' : 'neutral'">Level {{ $tier->tier_level }}</x-ui.badge>
                        </div>
                    @empty
                        <p class="text-slate-500">Menggunakan persetujuan satu tingkat (single-tier limit default).</p>
                    @endforelse
                </div>
            </div>

            <!-- Pengaturan Otorisasi PIC / Driver / Viewer + Divisi -->
            <div class="bms-card p-6 space-y-4">
                <h2 class="text-base font-semibold text-slate-900">Otorisasi Akun PIC / Pengemudi / Pemantau</h2>
                <form method="POST" action="{{ route('fleet-companies.pics.store', $fleetCompany) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 items-end">
                    @csrf
                    <div>
                        <label class="bms-label">Akun Pengguna Armada *</label>
                        <select name="user_id" required class="bms-select !py-1.5 !text-xs">
                            @foreach ($fleetUsersPool as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Penempatan Divisi</label>
                        <select name="fleet_division_id" class="bms-select !py-1.5 !text-xs">
                            <option value="">Lintas Seluruh Divisi Perusahaan</option>
                            @foreach ($fleetCompany->divisions as $div)
                                <option value="{{ $div->id }}">{{ $div->code }} — {{ $div->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Peran di Armada *</label>
                        <select name="fleet_role" class="bms-select !py-1.5 !text-xs">
                            <option value="pic_approver">PIC Penyetuju Estimasi</option>
                            <option value="viewer">Viewer (Pantau Saja)</option>
                            <option value="driver">Pengemudi (Driver)</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Limit Personal PIC</label>
                        <x-ui.number-input name="approval_limit" :value="$fleetCompany->approval_limit_amount ?? 5000000" mode="currency" size="sm" />
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Simpan Hak Akses PIC</button>
                    </div>
                </form>

                <div class="space-y-2 text-xs pt-2 border-t border-slate-200/60">
                    @forelse ($fleetCompany->fleetUsers as $fu)
                        <div class="flex items-center justify-between rounded-xl bg-white/65 px-3 py-2">
                            <div>
                                <span class="font-bold text-slate-900">{{ $fu->user?->name }}</span>
                                <span class="text-slate-500">({{ $fu->fleet_role }} • {{ $fu->division?->name ?? 'Semua Divisi' }})</span>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($fu->approval_limit !== null)
                                    <span class="text-blue-700 font-semibold">Max {{ Format::rupiah($fu->approval_limit) }}</span>
                                @endif
                                <x-ui.badge :variant="$fu->can_approve_estimate ? 'active' : 'neutral'">
                                    {{ $fu->can_approve_estimate ? 'Dapat Approve' : 'Pantau Saja' }}
                                </x-ui.badge>
                            </div>
                        </div>
                    @empty
                        <p class="text-slate-500">Belum ada akun PIC khusus yang ditautkan.</p>
                    @endforelse
                </div>
            </div>

            <!-- Tautkan & Mutasi Divisi Kendaraan -->
            <div class="bms-card p-6 space-y-4">
                <h2 class="text-base font-semibold text-slate-900">Penempatan & Mutasi Divisi Kendaraan</h2>
                <form method="POST" action="{{ route('fleet-companies.vehicles.store', $fleetCompany) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 items-end">
                    @csrf
                    <div>
                        <label class="bms-label">Pilih Kendaraan *</label>
                        <select name="vehicle_id" required class="bms-select !py-1.5 !text-xs">
                            @foreach ($linkableVehicles as $uv)
                                <option value="{{ $uv->id }}">{{ $uv->plate_number }} — {{ $uv->brand }} {{ $uv->model }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Divisi Penempatan</label>
                        <select name="fleet_division_id" class="bms-select !py-1.5 !text-xs">
                            <option value="">Tanpa Divisi Spesifik</option>
                            @foreach ($fleetCompany->divisions as $div)
                                <option value="{{ $div->id }}">{{ $div->code }} — {{ $div->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Catatan Penempatan / Mutasi</label>
                        <input type="text" name="notes" placeholder="Mutasi operasional ke divisi distribusi" class="bms-input !py-1.5 !text-xs">
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Simpan Penempatan Unit</button>
                    </div>
                </form>

                <div class="space-y-1.5 text-xs pt-2 border-t border-slate-200/60">
                    @forelse ($fleetCompany->placementHistories as $ph)
                        <div class="rounded-xl bg-white/65 px-3 py-2 text-[11px]">
                            <span class="font-bold text-slate-900">{{ $ph->vehicle?->plate_number }}</span>:
                            {{ $ph->fromDivision?->name ?? 'Awal' }} → <span class="font-semibold text-blue-700">{{ $ph->toDivision?->name ?? 'Tanpa Divisi' }}</span>
                            <span class="text-slate-400">({{ $ph->changed_at?->format('d/m/Y H:i') }} • {{ $ph->notes }})</span>
                        </div>
                    @empty
                        <p class="text-slate-500">Belum ada riwayat penempatan divisi unit.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endcan

    <!-- Phase 4C: Monthly Billing Statement -->
    <div class="mb-6 bms-card p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Monthly Billing Statement ({{ $monthlyStatement['statement_code'] }})</h2>
                <p class="text-xs text-slate-500">{{ $monthlyStatement['disclaimer'] }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('fleet-companies.monthly-statement.export', [$fleetCompany, 'period_ym' => $periodYm, 'fleet_division_id' => $effectiveDivisionId, 'format' => 'xlsx']) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Unduh Excel (.xlsx)</a>
                <a href="{{ route('fleet-companies.monthly-statement.export', [$fleetCompany, 'period_ym' => $periodYm, 'fleet_division_id' => $effectiveDivisionId, 'format' => 'pdf']) }}" class="bms-btn-primary !py-1.5 !px-3 !text-xs">Unduh PDF (.pdf)</a>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-5 text-xs">
            <div class="rounded-xl bg-white/70 p-3">
                <div class="text-slate-500">Nilai Jasa</div>
                <div class="mt-0.5 font-bold text-slate-900">{{ Format::rupiah($monthlyStatement['summary']['subtotal_services']) }}</div>
            </div>
            <div class="rounded-xl bg-white/70 p-3">
                <div class="text-slate-500">Suku Cadang</div>
                <div class="mt-0.5 font-bold text-slate-900">{{ Format::rupiah($monthlyStatement['summary']['subtotal_parts']) }}</div>
            </div>
            <div class="rounded-xl bg-white/70 p-3">
                <div class="text-slate-500">Total Statement</div>
                <div class="mt-0.5 font-bold text-blue-700">{{ Format::rupiah($monthlyStatement['summary']['grand_total']) }}</div>
            </div>
            <div class="rounded-xl bg-white/70 p-3">
                <div class="text-slate-500">Sisa Piutang Periode</div>
                <div class="mt-0.5 font-bold text-rose-700">{{ Format::rupiah($monthlyStatement['summary']['balance_due']) }}</div>
            </div>
            <div class="rounded-xl bg-white/70 p-3">
                <div class="text-slate-500">Lewat Jatuh Tempo</div>
                <div class="mt-0.5 font-bold text-amber-700">{{ $monthlyStatement['summary']['overdue_invoices_count'] }} inv ({{ Format::rupiah($monthlyStatement['summary']['overdue_balance_due']) }})</div>
            </div>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-white/80">
            <table class="min-w-full divide-y divide-white/70 text-xs">
                <thead>
                    <tr>
                        <th class="bms-th">Invoice / WO</th>
                        <th class="bms-th">Unit & Divisi</th>
                        <th class="bms-th">Jatuh Tempo</th>
                        <th class="bms-th">Jasa</th>
                        <th class="bms-th">Sparepart</th>
                        <th class="bms-th">Total</th>
                        <th class="bms-th">Terbayar/DP</th>
                        <th class="bms-th">Sisa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/50">
                    @forelse ($monthlyStatement['items'] as $item)
                        <tr>
                            <td class="bms-td font-semibold text-slate-900">{{ $item['invoice_number'] }}<div class="text-[11px] text-slate-500">{{ $item['wo_number'] }}</div></td>
                            <td class="bms-td">{{ $item['plate_number'] }}<div class="text-[11px] text-slate-500">{{ $item['division_name'] }}</div></td>
                            <td class="bms-td">
                                {{ $item['due_date'] ?? '-' }}
                                @if ($item['is_overdue'])
                                    <x-ui.badge variant="danger">Overdue</x-ui.badge>
                                @endif
                            </td>
                            <td class="bms-td">{{ Format::rupiah($item['subtotal_services']) }}</td>
                            <td class="bms-td">{{ Format::rupiah($item['subtotal_parts']) }}</td>
                            <td class="bms-td font-semibold">{{ Format::rupiah($item['grand_total']) }}</td>
                            <td class="bms-td text-emerald-700">{{ Format::rupiah($item['paid_amount'] + $item['dp_allocated_amount']) }}</td>
                            <td class="bms-td font-bold text-rose-700">{{ Format::rupiah($item['balance_due']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-6 text-center text-slate-500">Tidak ada invoice pada periode {{ $periodYm }} ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Phase 4C: Laporan Biaya Servis per Kendaraan -->
    <div class="bms-card p-6 space-y-4">
        <h2 class="text-base font-semibold text-slate-900">Laporan Biaya Servis per Kendaraan Armada</h2>
        <div class="overflow-x-auto rounded-2xl border border-white/80">
            <table class="min-w-full divide-y divide-white/70 text-xs">
                <thead>
                    <tr>
                        <th class="bms-th">Plat Nomor</th>
                        <th class="bms-th">Divisi</th>
                        <th class="bms-th">Jumlah WO</th>
                        <th class="bms-th">Biaya Jasa</th>
                        <th class="bms-th">Biaya Suku Cadang</th>
                        <th class="bms-th">Total Biaya Servis</th>
                        <th class="bms-th">Sisa Tagihan</th>
                        <th class="bms-th">Status Pembayaran</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/50">
                    @forelse ($vehicleCostReport['vehicles'] as $row)
                        <tr>
                            <td class="bms-td font-bold text-slate-900">{{ $row['plate_number'] }}<div class="font-normal text-slate-500">{{ $row['vehicle_label'] }}</div></td>
                            <td class="bms-td">{{ $row['division_name'] }}</td>
                            <td class="bms-td">{{ $row['work_orders_count'] }} WO</td>
                            <td class="bms-td">{{ Format::rupiah($row['service_cost']) }}</td>
                            <td class="bms-td">{{ Format::rupiah($row['sparepart_cost']) }}</td>
                            <td class="bms-td font-semibold text-slate-900">{{ Format::rupiah($row['total_service_cost']) }}</td>
                            <td class="bms-td font-bold text-rose-700">{{ Format::rupiah($row['balance_due']) }}</td>
                            <td class="bms-td"><x-ui.badge :variant="$row['payment_status'] === 'paid' ? 'active' : 'warning'">{{ strtoupper($row['payment_status']) }}</x-ui.badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-6 text-center text-slate-500">Belum ada data kendaraan/biaya pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
