<x-layouts.app :title="'Pelanggan: '.$customer->name">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Pelanggan', 'url' => route('customers.index')],
        ['label' => $customer->name],
    ]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $customer->name }}</h1>
                <x-ui.badge :variant="$customer->customer_type === 'company' ? 'info' : 'neutral'">
                    {{ $customer->customer_type === 'company' ? 'Perusahaan' : 'Perorangan' }}
                </x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">Kode: {{ $customer->customer_code }} • Telepon: {{ $customer->phone }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="bms-card p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Profil Pelanggan</h2>
            <form method="POST" action="{{ route('customers.update', $customer) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="bms-label">Jenis Pelanggan</label>
                    <select name="customer_type" class="bms-select">
                        <option value="individual" @selected($customer->customer_type === 'individual')>Perorangan</option>
                        <option value="company" @selected($customer->customer_type === 'company')>Perusahaan</option>
                    </select>
                </div>
                <div>
                    <label class="bms-label">Nama *</label>
                    <input type="text" name="name" value="{{ old('name', $customer->name) }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Telepon *</label>
                    <input type="text" name="phone" value="{{ old('phone', $customer->phone) }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Email</label>
                    <input type="email" name="email" value="{{ old('email', $customer->email) }}" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Kota</label>
                    <input type="text" name="city" value="{{ old('city', $customer->city) }}" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Alamat</label>
                    <textarea name="address" rows="2" class="bms-input">{{ old('address', $customer->address) }}</textarea>
                </div>
                <div>
                    <label class="bms-label">Catatan</label>
                    <textarea name="notes" rows="2" class="bms-input">{{ old('notes', $customer->notes) }}</textarea>
                </div>
                @can('update', $customer)
                    <button type="submit" class="bms-btn-primary w-full">Simpan Perubahan</button>
                @endcan
            </form>
        </div>

        <div class="bms-card p-6 lg:col-span-2">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-semibold text-slate-900">Kendaraan Terkait ({{ $customer->vehicles->count() }})</h2>
                @can('create', App\Models\Vehicle::class)
                    <button type="button" x-data x-on:click="$dispatch('open-modal', 'add-customer-vehicle')" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">+ Tambah Kendaraan</button>
                @endcan
            </div>

            <div class="space-y-3">
                @forelse ($customer->vehicles as $v)
                    <a href="{{ route('vehicles.show', $v) }}" class="flex items-center justify-between rounded-xl border border-slate-200 p-4 hover:border-indigo-300 transition">
                        <div>
                            <div class="text-sm font-bold text-slate-900">{{ $v->plate_number }} — {{ $v->brand }} {{ $v->model }} ({{ $v->production_year ?? '-' }})</div>
                            <div class="mt-0.5 text-xs text-slate-500">VIN: {{ $v->vin ?? '-' }} • Odometer: {{ number_format($v->current_odometer, 0, ',', '.') }} km</div>
                        </div>
                        <x-ui.badge variant="info">{{ $v->vehicleType?->name }}</x-ui.badge>
                    </a>
                @empty
                    <x-ui.empty-state title="Pelanggan ini belum memiliki kendaraan tercatat" />
                @endforelse
            </div>
        </div>
    </div>

    @can('create', App\Models\Vehicle::class)
        <x-ui.modal name="add-customer-vehicle" title="Daftarkan Kendaraan untuk Pelanggan Ini">
            <form method="POST" action="{{ route('vehicles.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="bms-label">Jenis Kendaraan *</label>
                        <select name="vehicle_type_id" required class="bms-select">
                            @foreach ($enabledVehicleTypes as $tvt)
                                <option value="{{ $tvt->vehicle_type_id }}">{{ $tvt->custom_label ?: $tvt->vehicleType?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Plat Nomor *</label>
                        <input type="text" name="plate_number" required class="bms-input" placeholder="B 1234 XYZ">
                    </div>
                    <div>
                        <label class="bms-label">Merek *</label>
                        <input type="text" name="brand" required class="bms-input" placeholder="Toyota">
                    </div>
                    <div>
                        <label class="bms-label">Model *</label>
                        <input type="text" name="model" required class="bms-input" placeholder="Avanza">
                    </div>
                    <div>
                        <label class="bms-label">Tahun Produksi</label>
                        <x-ui.number-input name="production_year" value="2024" mode="year" placeholder="2024" />
                    </div>
                    <div>
                        <label class="bms-label">Odometer Awal (km)</label>
                        <x-ui.number-input name="current_odometer" value="0" suffix="km" />
                    </div>
                </div>
                <div>
                    <label class="bms-label">Nomor Rangka (VIN)</label>
                    <input type="text" name="vin" class="bms-input">
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="bms-btn-primary">Simpan Kendaraan</button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
