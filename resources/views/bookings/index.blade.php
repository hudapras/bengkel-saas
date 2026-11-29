@php
    use App\Enums\BookingStatus;
    use App\Support\Format;
@endphp
<x-layouts.app title="Manajemen Booking Servis">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Booking']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Jadwal & Booking Kendaraan</h1>
            <p class="text-sm text-slate-500">
                Kebijakan DP Aktif: <strong>{{ strtoupper($dpSetting->dp_mode) }}</strong>
                @if ($dpSetting->dp_mode !== 'none')
                    ({{ $dpSetting->calculation_type === 'percentage' ? $dpSetting->percentage_value.'% dari estimasi' : Format::rupiah($dpSetting->fixed_amount) }})
                @endif
            </p>
        </div>

        @can('create', App\Models\Booking::class)
            <div class="flex flex-wrap gap-2">
                @if (!auth()->user()?->isCustomer() && !auth()->user()?->isFleetManager())
                    <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-walkin-booking')" class="bms-btn-secondary">+ Walk-in (Kendaraan Baru/Lama)</button>
                @endif
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-booking')" class="bms-btn-primary">+ Buat Booking Terjadwal</button>
            </div>
        @endcan
    </div>

    <!-- Papan Kapasitas Slot Cabang -->
    @if ($activeBranch && $slots->isNotEmpty())
        <div class="bms-card mb-6 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Ketersediaan Slot — {{ $activeBranch->name }}</h2>
                    <p class="text-xs text-slate-500">Tanggal: {{ $selectedDate }} (Kapasitas maks: {{ $activeBranch->slot_capacity_per_hour }} unit/jam)</p>
                </div>
                <form method="GET" action="{{ route('bookings.index') }}" class="flex items-center gap-2">
                    <input type="date" name="slot_date" value="{{ $selectedDate }}" class="bms-input !py-1.5 !text-xs">
                    <button type="submit" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Cek Tanggal</button>
                </form>
            </div>
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:grid-cols-8">
                @foreach ($slots as $slot)
                    <div class="rounded-lg border p-2.5 text-center {{ $slot['is_available'] ? 'border-emerald-200 bg-emerald-50/50' : 'border-rose-200 bg-rose-50/60' }}">
                        <div class="text-xs font-bold text-slate-900">{{ $slot['time'] }}</div>
                        <div class="mt-0.5 text-[11px] {{ $slot['is_available'] ? 'text-emerald-700' : 'text-rose-700 font-semibold' }}">
                            Sisa {{ $slot['available_count'] }} / {{ $slot['capacity'] }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Filter Daftar Booking -->
    <form method="GET" action="{{ route('bookings.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label class="bms-label">Pencarian</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nomor booking, plat nomor, atau nama pelanggan..." class="bms-input">
        </div>
        <div class="w-44">
            <label class="bms-label">Tanggal Servis</label>
            <input type="date" name="date" value="{{ request('date') }}" class="bms-input">
        </div>
        <div class="w-48">
            <label class="bms-label">Status Booking</label>
            <select name="status" class="bms-select">
                <option value="">Semua Status</option>
                @foreach (BookingStatus::cases() as $st)
                    <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ $st->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="bms-btn-secondary">Filter</button>
    </form>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">No. Booking</th>
                        <th class="bms-th">Jadwal & Cabang</th>
                        <th class="bms-th">Pelanggan & Kendaraan</th>
                        <th class="bms-th">DP</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($bookings as $bk)
                        <tr>
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $bk->booking_number }}</div>
                                <div class="text-xs text-slate-500">{{ $bk->is_walk_in ? 'Walk-in' : 'Terjadwal' }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-800">{{ Format::tanggal($bk->booking_date) }} • {{ substr((string) $bk->booking_time, 0, 5) }}</div>
                                <div class="text-slate-500">{{ $bk->branch?->name }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-800">{{ $bk->vehicle?->plate_number }} ({{ $bk->vehicle?->brand }} {{ $bk->vehicle?->model }})</div>
                                <div class="text-slate-500">{{ $bk->customer?->name }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                @if ((float) $bk->dp_required_amount > 0)
                                    <div>Wajib: {{ Format::rupiah($bk->dp_required_amount) }}</div>
                                    <div class="text-slate-500">Dibayar: {{ Format::rupiah($bk->dp_paid_amount) }} ({{ $bk->dp_status }})</div>
                                @else
                                    <span class="text-slate-400">Tanpa DP</span>
                                @endif
                            </td>
                            <td class="bms-td">
                                <x-ui.badge :variant="$bk->statusEnum()->badgeVariant()">{{ $bk->statusEnum()->label() }}</x-ui.badge>
                            </td>
                            <td class="bms-td text-right">
                                <a href="{{ route('bookings.show', $bk) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada data booking" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $bookings->links() }}</div>
    </div>

    <!-- Modal Booking Terjadwal -->
    <x-ui.modal name="create-booking" title="Buat Booking Servis Terjadwal" maxWidth="max-w-2xl">
        <form method="POST" action="{{ route('bookings.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="bms-label">Cabang Bengkel *</label>
                    <select name="branch_id" required class="bms-select">
                        @foreach ($branches as $br)
                            <option value="{{ $br->id }}" @selected($activeBranch && $activeBranch->id === $br->id)>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if (!auth()->user()?->isCustomer() && !auth()->user()?->isFleetManager())
                    <div>
                        <label class="bms-label">Pelanggan *</label>
                        <select name="customer_id" required class="bms-select">
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }})</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <label class="bms-label">Pilih Kendaraan *</label>
                    <select name="vehicle_id" required class="bms-select">
                        @foreach ($vehicles as $v)
                            <option value="{{ $v->id }}">{{ $v->plate_number }} — {{ $v->brand }} {{ $v->model }} ({{ $v->customer?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="bms-label">Tanggal Servis *</label>
                    <input type="date" name="booking_date" value="{{ $selectedDate }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Jam Slot *</label>
                    <select name="booking_time" required class="bms-select">
                        @foreach (['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'] as $tm)
                            <option value="{{ $tm }}">{{ $tm }} WIB</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($serviceCatalog->isNotEmpty())
                <div>
                    <label class="bms-label">Pilih Jenis Layanan</label>
                    <div class="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 p-3 text-xs sm:grid-cols-2 max-h-36 overflow-y-auto">
                        @foreach ($serviceCatalog as $svc)
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="service_ids[]" value="{{ $svc->id }}" class="rounded border-slate-300 text-indigo-600">
                                <span>{{ $svc->name }} ({{ Format::rupiah($svc->base_price) }})</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div>
                <label class="bms-label">Keluhan Kendaraan *</label>
                <textarea name="complaint" rows="2" required class="bms-input" placeholder="Jelaskan keluhan atau permintaan servis..."></textarea>
            </div>
            <div class="flex justify-end pt-2">
                <button type="submit" class="bms-btn-primary">Simpan Booking</button>
            </div>
        </form>
    </x-ui.modal>

    <!-- Modal Walk-in Tanpa Kendaraan Terdaftar -->
    @if (!auth()->user()?->isCustomer() && !auth()->user()?->isFleetManager())
        <x-ui.modal name="create-walkin-booking" title="Penerimaan Booking Walk-in Cepat" maxWidth="max-w-2xl">
            <form method="POST" action="{{ route('bookings.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="is_walk_in" value="1">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Nama Pelanggan Baru *</label>
                        <input type="text" name="walkin_customer_name" required class="bms-input" placeholder="Nama pelanggan walk-in">
                    </div>
                    <div>
                        <label class="bms-label">Nomor Telepon *</label>
                        <input type="text" name="walkin_customer_phone" required class="bms-input" placeholder="0812xxxxxxxx">
                    </div>
                    <div>
                        <label class="bms-label">Jenis Kendaraan *</label>
                        <select name="walkin_vehicle_type_id" required class="bms-select">
                            @foreach ($enabledVehicleTypes as $tvt)
                                <option value="{{ $tvt->vehicle_type_id }}">{{ $tvt->custom_label ?: $tvt->vehicleType?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Plat Nomor *</label>
                        <input type="text" name="walkin_plate_number" required class="bms-input" placeholder="B 8899 WLK">
                    </div>
                    <div>
                        <label class="bms-label">Merek *</label>
                        <input type="text" name="walkin_brand" required class="bms-input" placeholder="Toyota / Honda">
                    </div>
                    <div>
                        <label class="bms-label">Model *</label>
                        <input type="text" name="walkin_model" required class="bms-input" placeholder="Avanza / Beat">
                    </div>
                    <div>
                        <label class="bms-label">Tanggal Masuk *</label>
                        <input type="date" name="booking_date" value="{{ now()->toDateString() }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Slot Jam *</label>
                        <select name="booking_time" required class="bms-select">
                            @foreach (['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'] as $tm)
                                <option value="{{ $tm }}">{{ $tm }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="bms-label">Keluhan Pelanggan *</label>
                    <textarea name="complaint" rows="2" required class="bms-input"></textarea>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Daftarkan Walk-in</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
