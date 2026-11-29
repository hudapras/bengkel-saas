@php use App\Support\Format; @endphp
<x-layouts.app :title="'Kendaraan: '.$vehicle->plate_number">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Kendaraan', 'url' => route('vehicles.index')],
        ['label' => $vehicle->plate_number],
    ]" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $vehicle->plate_number }} — {{ $vehicle->brand }} {{ $vehicle->model }}</h1>
                <x-ui.badge :variant="$vehicle->integration_status">{{ $vehicle->integration_status }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                UUID Permanen: {{ $vehicle->uuid }} • External ID: {{ $vehicle->external_vehicle_id ?? 'Belum terhubung' }}
            </p>
        </div>

        @if (auth()->user()?->hasPermissionTo('integrations.manage'))
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('vehicles.sync-register', $vehicle) }}">
                    @csrf
                    <button type="submit" class="bms-btn-secondary">Registrasi ke Aplikasi Kendaraan</button>
                </form>
                <form method="POST" action="{{ route('vehicles.sync-odometer', $vehicle) }}">
                    @csrf
                    <button type="submit" class="bms-btn-primary">Sinkronkan Odometer ({{ number_format($vehicle->current_odometer, 0, ',', '.') }} km)</button>
                </form>
            </div>
        @endif
    </div>

    @if ($vehicle->odometer_needs_verification)
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
            <strong>Perlu Verifikasi Odometer:</strong> {{ $vehicle->odometer_verification_note }}
            (Nilai sebelumnya: {{ number_format($vehicle->previous_odometer ?? 0, 0, ',', '.') }} km).
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="bms-card p-6 lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Spesifikasi & Kepemilikan Kendaraan</h2>
            <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @if ($customers->isNotEmpty())
                        <div>
                            <label class="bms-label">Pemilik Saat Ini *</label>
                            <select name="customer_id" class="bms-select">
                                @foreach ($customers as $c)
                                    <option value="{{ $c->id }}" @selected($vehicle->customer_id === $c->id)>{{ $c->name }} ({{ $c->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label class="bms-label">Jenis Kendaraan</label>
                        <select name="vehicle_type_id" class="bms-select">
                            @foreach ($allTenantTypes as $tvt)
                                <option value="{{ $tvt->vehicle_type_id }}" @selected($vehicle->vehicle_type_id === $tvt->vehicle_type_id)>
                                    {{ $tvt->custom_label ?: $tvt->vehicleType?->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Plat Nomor *</label>
                        <input type="text" name="plate_number" value="{{ old('plate_number', $vehicle->plate_number) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Nomor Rangka (VIN)</label>
                        <input type="text" name="vin" value="{{ old('vin', $vehicle->vin) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Merek *</label>
                        <input type="text" name="brand" value="{{ old('brand', $vehicle->brand) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Model *</label>
                        <input type="text" name="model" value="{{ old('model', $vehicle->model) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Tahun Produksi</label>
                        <x-ui.number-input name="production_year" :value="$vehicle->production_year" mode="year" placeholder="2024" />
                    </div>
                    <div>
                        <label class="bms-label">Warna</label>
                        <input type="text" name="color" value="{{ old('color', $vehicle->color) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Nomor Mesin</label>
                        <input type="text" name="engine_number" value="{{ old('engine_number', $vehicle->engine_number) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Odometer Saat Ini (km)</label>
                        <x-ui.number-input name="current_odometer" :value="$vehicle->current_odometer" suffix="km" />
                    </div>
                </div>

                @if ($vehicle->odometer_needs_verification)
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-amber-800">
                        <input type="checkbox" name="mark_odometer_verified" value="1" class="rounded border-amber-400 text-indigo-600">
                        <span>Konfirmasi bahwa odometer telah diverifikasi fisik dan valid</span>
                    </label>
                @endif

                <div>
                    <label class="bms-label">Catatan Teknis</label>
                    <textarea name="notes" rows="2" class="bms-input">{{ old('notes', $vehicle->notes) }}</textarea>
                </div>

                @can('update', $vehicle)
                    <div class="pt-2">
                        <button type="submit" class="bms-btn-primary">Simpan Data Kendaraan</button>
                    </div>
                @endcan
            </form>
        </div>

        <div class="space-y-6">
            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-3">Riwayat Kepemilikan & Plat</h2>
                <div class="space-y-3 text-xs">
                    @forelse ($vehicle->ownershipHistories as $hist)
                        <div class="rounded-lg border border-slate-200 p-3">
                            <div class="font-semibold text-slate-900">{{ $hist->newCustomer?->name }} ({{ $hist->plate_number_snapshot }})</div>
                            <div class="text-slate-500">{{ $hist->notes }}</div>
                            <div class="mt-1 text-[11px] text-slate-400">{{ Format::tanggalWaktu($hist->created_at) }} • {{ number_format($hist->odometer_snapshot, 0, ',', '.') }} km</div>
                        </div>
                    @empty
                        <div class="text-slate-500">Belum ada perubahan riwayat.</div>
                    @endforelse
                </div>
            </div>

            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-3">Jadwal & Riwayat Pengingat Servis (F-13)</h2>
                @can('update', $vehicle)
                    <form method="POST" action="{{ route('vehicles.reminders.store', $vehicle) }}" class="mb-4 space-y-2 rounded-2xl border border-white/90 bg-white/60 p-3 text-xs">
                        @csrf
                        <div>
                            <label class="bms-label">Tanggal Servis Berikutnya *</label>
                            <input type="date" name="scheduled_date" value="{{ now()->addMonths(6)->toDateString() }}" required class="bms-input !py-1.5 !text-xs">
                        </div>
                        <div>
                            <label class="bms-label">Target Odometer (Opsional)</label>
                            <x-ui.number-input name="target_odometer" :value="$vehicle->current_odometer > 0 ? $vehicle->current_odometer + 10000 : ''" suffix="km" size="sm" />
                        </div>
                        <button type="submit" class="bms-btn-secondary w-full !py-1.5 !text-xs">+ Jadwalkan Pengingat</button>
                    </form>
                @endcan
                <div class="space-y-2.5 text-xs">
                    @forelse ($vehicle->serviceReminders ?? [] as $rem)
                        <div class="rounded-xl border border-slate-200 p-3 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-900">{{ $rem->reminder_number }}</span>
                                <x-ui.badge :variant="$rem->status === 'completed' || $rem->status === 'sent' ? 'active' : ($rem->status === 'cancelled' || $rem->status === 'failed' ? 'danger' : 'info')">
                                    {{ strtoupper($rem->status) }}
                                </x-ui.badge>
                            </div>
                            <div class="text-slate-600">
                                Target Tanggal: <strong>{{ Format::tanggal($rem->scheduled_date) }}</strong>
                                @if ($rem->target_odometer)
                                    • Target KM: <strong>{{ number_format($rem->target_odometer, 0, ',', '.') }} km</strong>
                                @else
                                    • <em>Tanpa target odometer</em>
                                @endif
                            </div>
                            @if ($rem->sourceWorkOrder)
                                <div class="text-[11px] text-slate-400">Sumber WO: {{ $rem->sourceWorkOrder->wo_number }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="text-slate-500">Belum ada pengingat servis terjadwal untuk kendaraan ini.</div>
                    @endforelse
                </div>
            </div>

            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-3">Log Event Integrasi Kendaraan</h2>
                <div class="space-y-2.5 text-xs">
                    @forelse ($integrationEvents as $ev)
                        <div class="rounded-lg border border-slate-200 p-3">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-slate-800">{{ $ev->event_type }}</span>
                                <x-ui.badge :variant="$ev->status === 'succeeded' ? 'active' : 'warning'">{{ $ev->status }}</x-ui.badge>
                            </div>
                            <div class="mt-1 text-[11px] text-slate-400">{{ Format::tanggalWaktu($ev->created_at) }} • Percobaan: {{ $ev->attempts }}</div>
                        </div>
                    @empty
                        <div class="text-slate-500">Belum ada pengiriman event integrasi untuk unit ini.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
