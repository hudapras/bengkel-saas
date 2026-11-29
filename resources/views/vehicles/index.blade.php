<x-layouts.app title="Master Kendaraan">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kendaraan']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Master Data Kendaraan</h1>
            <p class="text-sm text-slate-500">Cari berdasarkan plat nomor, VIN, atau pemilik; terhubung dengan ID permanen aplikasi kendaraan.</p>
        </div>
        <div class="flex gap-2">
            @if (auth()->user()?->hasPermissionTo('vehicles.view'))
                <a href="{{ route('vehicles.export') }}" class="bms-btn-secondary">Ekspor CSV</a>
            @endif
            @can('create', App\Models\Vehicle::class)
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-vehicle')" class="bms-btn-primary">+ Tambah Kendaraan</button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3 mb-5">
        <form method="GET" action="{{ route('vehicles.index') }}" class="bms-card p-4 lg:col-span-2 flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[200px]">
                <label class="bms-label">Pencarian Lokal</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Plat nomor, VIN, merek, atau pemilik..." class="bms-input">
            </div>
            <div class="w-44">
                <label class="bms-label">Jenis Kendaraan</label>
                <select name="vehicle_type_id" class="bms-select">
                    <option value="">Semua Jenis</option>
                    @foreach ($enabledTypes as $tvt)
                        <option value="{{ $tvt->vehicle_type_id }}" @selected((int) request('vehicle_type_id') === $tvt->vehicle_type_id)>
                            {{ $tvt->custom_label ?: $tvt->vehicleType?->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="bms-btn-secondary">Cari</button>
        </form>

        @if (auth()->user()?->hasPermissionTo('integrations.view'))
            <form method="GET" action="{{ route('vehicles.index') }}" class="bms-card p-4 flex items-end gap-2">
                <div class="flex-1">
                    <label class="bms-label">Cari di Aplikasi Kendaraan (Mock Provider)</label>
                    <input type="text" name="external_q" value="{{ request('external_q') }}" placeholder="Contoh: Suzuki / D 7788" class="bms-input">
                </div>
                <button type="submit" class="bms-btn-secondary">Cek API</button>
            </form>
        @endif
    </div>

    @if (is_array($externalMatches))
        <div class="bms-card mb-5 p-4 border-indigo-200 bg-indigo-50/40">
            <div class="text-xs font-bold uppercase text-indigo-700 mb-2">Hasil Pencarian Aplikasi Kendaraan Eksternal ({{ count($externalMatches) }} ditemukan)</div>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($externalMatches as $ext)
                    <div class="rounded-lg border border-indigo-200 bg-white p-3 text-xs">
                        <div class="font-bold text-slate-900">{{ $ext['plate_reference'] }} — {{ $ext['brand'] }} {{ $ext['model'] }}</div>
                        <div class="text-slate-500">Ext ID: {{ $ext['external_vehicle_id'] }} • VIN: {{ $ext['vin'] }}</div>
                        <div class="text-slate-500">Pemilik: {{ $ext['owner_name'] }} ({{ number_format($ext['current_odometer'], 0, ',', '.') }} km)</div>
                    </div>
                @empty
                    <div class="text-xs text-slate-500">Tidak ada data kendaraan eksternal yang cocok.</div>
                @endforelse
            </div>
        </div>
    @endif

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Plat Nomor & VIN</th>
                        <th class="bms-th">Kendaraan</th>
                        <th class="bms-th">Pemilik</th>
                        <th class="bms-th">Odometer</th>
                        <th class="bms-th">Integrasi</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($vehicles as $v)
                        <tr>
                            <td class="bms-td">
                                <div class="font-bold text-slate-900">{{ $v->plate_number }}</div>
                                <div class="text-xs text-slate-500">VIN: {{ $v->vin ?? '-' }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-800">{{ $v->brand }} {{ $v->model }} ({{ $v->production_year ?? '-' }})</div>
                                <div class="text-slate-500">{{ $v->vehicleType?->name }} • {{ strtoupper($v->transmission ?? '-') }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div class="font-medium text-slate-800">{{ $v->customer?->name }}</div>
                                <div class="text-slate-400">{{ $v->customer?->phone }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold">{{ number_format($v->current_odometer, 0, ',', '.') }} km</div>
                                @if ($v->odometer_needs_verification)
                                    <x-ui.badge variant="warning">Perlu Verifikasi</x-ui.badge>
                                @endif
                            </td>
                            <td class="bms-td">
                                <x-ui.badge :variant="$v->integration_status">{{ $v->integration_status }}</x-ui.badge>
                            </td>
                            <td class="bms-td text-right">
                                <a href="{{ route('vehicles.show', $v) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada kendaraan terdaftar" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $vehicles->links() }}</div>
    </div>

    @can('create', App\Models\Vehicle::class)
        <x-ui.modal name="create-vehicle" title="Tambah Kendaraan Baru" maxWidth="max-w-2xl">
            <form method="POST" action="{{ route('vehicles.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Pemilik (Pelanggan) *</label>
                        <select name="customer_id" required class="bms-select">
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Jenis Kendaraan *</label>
                        <select name="vehicle_type_id" required class="bms-select">
                            @foreach ($enabledTypes as $tvt)
                                <option value="{{ $tvt->vehicle_type_id }}">{{ $tvt->custom_label ?: $tvt->vehicleType?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Plat Nomor *</label>
                        <input type="text" name="plate_number" required class="bms-input" placeholder="B 1234 XYZ">
                    </div>
                    <div>
                        <label class="bms-label">Nomor Rangka (VIN)</label>
                        <input type="text" name="vin" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Merek *</label>
                        <input type="text" name="brand" required class="bms-input" placeholder="Honda / Toyota / Mitsubishi">
                    </div>
                    <div>
                        <label class="bms-label">Model *</label>
                        <input type="text" name="model" required class="bms-input" placeholder="Brio / Innova / Canter">
                    </div>
                    <div>
                        <label class="bms-label">Tahun Produksi</label>
                        <x-ui.number-input name="production_year" value="2024" mode="year" placeholder="2024" />
                    </div>
                    <div>
                        <label class="bms-label">Odometer Saat Ini (km)</label>
                        <x-ui.number-input name="current_odometer" value="0" suffix="km" />
                    </div>
                    <div>
                        <label class="bms-label">Transmisi</label>
                        <select name="transmission" class="bms-select">
                            <option value="automatic">Automatic</option>
                            <option value="cvt">CVT</option>
                            <option value="manual">Manual</option>
                            <option value="ev">EV / Listrik</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Bahan Bakar</label>
                        <select name="fuel_type" class="bms-select">
                            <option value="bensin">Bensin</option>
                            <option value="diesel">Diesel / Solar</option>
                            <option value="hybrid">Hybrid</option>
                            <option value="listrik">Listrik</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="bms-label">Catatan Kendaraan</label>
                    <textarea name="notes" rows="2" class="bms-input"></textarea>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Kendaraan</button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
