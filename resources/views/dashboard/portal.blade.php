@php use App\Support\Format; @endphp
<x-layouts.app title="Portal Pelanggan & Armada">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">
                {{ $user->isFleetManager() ? 'Portal Armada Perusahaan' : 'Portal Pelanggan' }} — {{ $tenant->name }}
            </h1>
            <p class="text-sm text-slate-500">Pantau jadwal booking, progres Work Order, dan kendaraan terdaftar milik Anda.</p>
        </div>
        <a href="{{ route('bookings.index') }}" class="bms-btn-primary">+ Buat Booking Servis</a>
    </div>

    @if (($pendingEstimates ?? collect())->isNotEmpty())
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-5 space-y-3">
            <div class="text-sm font-bold text-amber-950">Estimasi Menunggu Persetujuan Anda ({{ $pendingEstimates->count() }})</div>
            <div class="divide-y divide-amber-200/70">
                @foreach ($pendingEstimates as $est)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                        <div class="text-xs text-amber-900">
                            <strong>{{ $est->estimate_number }} ({{ $est->currentVersion?->version_code }})</strong> •
                            {{ $est->vehicle?->plate_number }} •
                            Total: <strong>{{ Format::rupiah($est->currentVersion?->grand_total ?? 0) }}</strong>
                        </div>
                        <a href="{{ route('work-orders.show', [$est->work_order_id, 'tab' => 'approval']) }}" class="bms-btn-primary !py-1.5 !px-3 !text-xs">
                            Tinjau & Beri Keputusan
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 mb-6">
        <div class="bms-card overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-4 text-sm font-semibold text-slate-900">Booking Servis Saya</div>
            <div class="divide-y divide-slate-100">
                @forelse ($myBookings ?? [] as $bk)
                    <a href="{{ route('bookings.show', $bk) }}" class="flex items-center justify-between px-6 py-3.5 hover:bg-slate-50">
                        <div>
                            <div class="text-sm font-semibold text-slate-900">{{ $bk->booking_number }} — {{ $bk->vehicle?->plate_number }}</div>
                            <div class="text-xs text-slate-500">{{ Format::tanggal($bk->booking_date) }} {{ substr((string) $bk->booking_time, 0, 5) }} • {{ $bk->branch?->name }}</div>
                        </div>
                        <x-ui.badge :variant="$bk->statusEnum()->badgeVariant()">{{ $bk->statusEnum()->label() }}</x-ui.badge>
                    </a>
                @empty
                    <div class="p-6"><x-ui.empty-state title="Belum ada jadwal booking" /></div>
                @endforelse
            </div>
        </div>

        <div class="bms-card overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-4 text-sm font-semibold text-slate-900">Progres Servis (Work Order)</div>
            <div class="divide-y divide-slate-100">
                @forelse ($myWorkOrders ?? [] as $wo)
                    <a href="{{ route('work-orders.show', $wo) }}" class="flex items-center justify-between px-6 py-3.5 hover:bg-slate-50">
                        <div>
                            <div class="text-sm font-semibold text-slate-900">{{ $wo->wo_number }} — {{ $wo->vehicle?->plate_number }}</div>
                            <div class="text-xs text-slate-500">{{ $wo->branch?->name }} • {{ $wo->complaint }}</div>
                        </div>
                        <x-ui.badge :variant="$wo->statusEnum()->badgeVariant()">{{ $wo->statusEnum()->label() }}</x-ui.badge>
                    </a>
                @empty
                    <div class="p-6"><x-ui.empty-state title="Belum ada Work Order berjalan" /></div>
                @endforelse
            </div>
        </div>
    </div>

    <h2 class="mb-3 text-sm font-semibold text-slate-900">Daftar Kendaraan Saya</h2>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        @forelse ($myVehicles as $v)
            <a href="{{ route('vehicles.show', $v) }}" class="bms-card p-5 hover:border-indigo-300 transition">
                <div class="flex items-center justify-between">
                    <span class="rounded-md bg-slate-900 px-2.5 py-1 text-xs font-bold text-white">{{ $v->plate_number }}</span>
                    <x-ui.badge variant="info">{{ $v->vehicleType?->name }}</x-ui.badge>
                </div>
                <div class="mt-3 text-base font-semibold text-slate-900">{{ $v->brand }} {{ $v->model }} ({{ $v->production_year ?? '-' }})</div>
                <div class="mt-1 text-xs text-slate-500">Odometer Terakhir: {{ number_format($v->current_odometer, 0, ',', '.') }} km</div>
            </a>
        @empty
            <div class="col-span-full"><x-ui.empty-state title="Belum ada kendaraan terhubung ke akun Anda" /></div>
        @endforelse
    </div>
</x-layouts.app>
