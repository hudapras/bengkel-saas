@php use App\Support\Format; @endphp
<x-layouts.app title="Dashboard Operasional Bengkel">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Dashboard Operasional — {{ $tenant->name }}</h1>
            <p class="text-sm text-slate-500">
                Halo, <strong>{{ $user->name }}</strong> ({{ $user->primaryRole()?->name }})
                @if ($activeBranch) • Cabang Aktif: <strong>{{ $activeBranch->name }}</strong> @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($user->hasPermissionTo('bookings.create'))
                <a href="{{ route('bookings.index') }}" class="bms-btn-secondary">+ Booking / Walk-in</a>
            @endif
            @if ($user->hasPermissionTo('checkins.create'))
                <a href="{{ route('checkins.index') }}" class="bms-btn-primary">+ Check-in Kendaraan</a>
            @endif
        </div>
    </div>

    <!-- Metrik Operasional Harian Aktual (Section 8) -->
    <div class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-500">Ringkasan Operasional Real-Time</div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <x-ui.stat-card label="Booking Hari Ini" :value="$operational['bookings_today']" hint="Jadwal servis hari ini" tone="indigo" />
        <x-ui.stat-card label="Kendaraan Masuk" :value="$operational['checkins_today']" hint="Check-in hari ini" tone="sky" />
        <x-ui.stat-card label="WO Menunggu Approval" :value="$operational['wo_waiting_approval']" hint="Menunggu persetujuan estimasi" tone="amber" />
        <x-ui.stat-card label="WO Sedang Dikerjakan" :value="$operational['wo_in_progress']" hint="Dalam pengerjaan mekanik" tone="indigo" />
        <x-ui.stat-card label="WO Menunggu Sparepart" :value="$operational['wo_waiting_parts']" hint="Menunggu ketersediaan part" tone="amber" />
        <x-ui.stat-card label="WO Menunggu QC" :value="$operational['wo_waiting_qc']" hint="Pemeriksaan kualitas akhir" tone="sky" />
        <x-ui.stat-card label="Kendaraan Siap Diambil" :value="$operational['wo_ready_for_pickup']" hint="Lulus QC & siap serah terima" tone="emerald" />
        <x-ui.stat-card
            label="DP Diterima Hari Ini"
            :value="Format::rupiah($operational['dp_received_today'])"
            :hint="$operational['dp_waiting_verification'] > 0 ? $operational['dp_waiting_verification'].' bukti transfer menunggu verifikasi' : 'Titipan uang muka (bukan penjualan)'"
            tone="emerald"
        />
        <x-ui.stat-card label="Piutang Berjalan" :value="Format::rupiah($operational['receivables_total'])" hint="Tagihan tempo belum lunas" tone="rose" />
        <x-ui.stat-card
            label="Master Pelanggan / Unit"
            :value="$stats['total_customers'].' / '.$stats['total_vehicles']"
            :hint="$stats['odometer_alerts'] > 0 ? $stats['odometer_alerts'].' unit perlu verifikasi odometer' : $stats['active_branches'].' cabang aktif'"
            tone="indigo"
        />
    </div>

    <!-- Work Order Terbaru & Aktivitas Audit Terbaru -->
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="bms-card overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Work Order Terbaru</h2>
                @if ($user->hasPermissionTo('work_orders.view'))
                    <a href="{{ route('work-orders.index') }}" class="text-xs font-medium text-indigo-600 hover:underline">Lihat semua WO</a>
                @endif
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($recentWorkOrders as $wo)
                    <a href="{{ route('work-orders.show', $wo) }}" class="flex items-center justify-between px-6 py-3.5 hover:bg-slate-50">
                        <div>
                            <div class="text-sm font-semibold text-slate-900">{{ $wo->wo_number }} — {{ $wo->vehicle?->plate_number }}</div>
                            <div class="text-xs text-slate-500">{{ $wo->customer?->name }} • {{ $wo->complaint }}</div>
                        </div>
                        <x-ui.badge :variant="$wo->statusEnum()->badgeVariant()">{{ $wo->statusEnum()->label() }}</x-ui.badge>
                    </a>
                @empty
                    <div class="p-6"><x-ui.empty-state title="Belum ada Work Order tercatat" description="Lakukan Booking atau Check-in kendaraan untuk menerbitkan Work Order." /></div>
                @endforelse
            </div>
        </div>

        <div class="bms-card overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Aktivitas Terbaru Bengkel</h2>
                @if ($user->hasPermissionTo('audit_logs.view'))
                    <a href="{{ route('audit-logs.index') }}" class="text-xs font-medium text-indigo-600 hover:underline">Audit Log</a>
                @endif
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($recentActivities as $act)
                    <div class="px-6 py-3.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-800">{{ $act->action }}</span>
                            <span class="text-slate-400">{{ Format::tanggalWaktu($act->created_at) }}</span>
                        </div>
                        <div class="mt-0.5 text-slate-500">Oleh {{ $act->user?->name ?? 'Sistem' }} pada modul {{ $act->module }}</div>
                    </div>
                @empty
                    <div class="p-6 text-xs text-slate-500">Aktivitas sistem tampil sesuai hak akses role Anda.</div>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
