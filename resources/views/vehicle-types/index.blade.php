@php use App\Support\Format; @endphp
<x-layouts.app title="Pengaturan Jenis Kendaraan">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Jenis Kendaraan']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Pengaturan Jenis Kendaraan & Katalog Jasa</h1>
            <p class="text-sm text-slate-500">Kelola konfigurasi Mobil, Motor, dan Truk, interval pengingat servis, checklist inspeksi, dan katalog jasa dasar per tenant.</p>
        </div>
        @if (auth()->user()?->hasPermissionTo('vehicle_types.manage'))
            <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-service-catalog')" class="bms-btn-primary">+ Tambah Katalog Jasa</button>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        @foreach ($configurations as $cfg)
            <div class="bms-card p-6">
                <form method="POST" action="{{ route('vehicle-types.update', $cfg->id) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">{{ $cfg->vehicleType?->name }}</h2>
                            <span class="text-xs text-slate-400">Kode Sistem: {{ $cfg->vehicleType?->code }}</span>
                        </div>
                        <x-ui.badge :variant="$cfg->is_enabled ? 'active' : 'inactive'">
                            {{ $cfg->is_enabled ? 'Aktif' : 'Nonaktif' }}
                        </x-ui.badge>
                    </div>

                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                        <input type="checkbox" name="is_enabled" value="1" @checked($cfg->is_enabled) class="rounded border-slate-300 text-indigo-600">
                        <span>Aktifkan untuk penerimaan kendaraan baru</span>
                    </label>

                    <div>
                        <label class="bms-label">Label Kustom Bengkel (Opsional)</label>
                        <input type="text" name="custom_label" value="{{ $cfg->custom_label }}" placeholder="{{ $cfg->vehicleType?->name }}" class="bms-input">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="bms-label">Interval Servis (km) *</label>
                            <x-ui.number-input name="service_interval_km" :value="$cfg->service_interval_km" suffix="km" :required="true" />
                        </div>
                        <div>
                            <label class="bms-label">Interval Waktu (Bulan) *</label>
                            <x-ui.number-input name="service_interval_months" :value="$cfg->service_interval_months" suffix="bln" :required="true" />
                        </div>
                    </div>

                    <div>
                        <label class="bms-label">Item Checklist Inspeksi Masuk (1 baris per item)</label>
                        <textarea name="checklist_items_text" rows="4" class="bms-input text-xs">{{ implode("\n", $cfg->checklist_config ?? []) }}</textarea>
                    </div>

                    <div class="rounded-2xl border border-slate-200/80 bg-white/60 p-3 space-y-2">
                        <input type="hidden" name="qc_required_present" value="1">
                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800">
                            <input type="checkbox" name="qc_required" value="1" @checked($cfg->qc_required ?? true) class="rounded border-slate-300 text-indigo-600">
                            <span>Wajib Lulus Quality Control (QC) Sebelum Siap Diambil</span>
                        </label>
                        <div>
                            <label class="bms-label">Item Checklist QC Akhir (1 baris per item)</label>
                            <textarea name="qc_checklist_items_text" rows="3" placeholder="Kosongkan untuk memakai standar QC bengkel" class="bms-input text-xs">{{ implode("\n", $cfg->qc_checklist_config ?? []) }}</textarea>
                        </div>
                    </div>

                    @if (auth()->user()?->hasPermissionTo('vehicle_types.manage'))
                        <button type="submit" class="bms-btn-primary w-full">Simpan Konfigurasi {{ $cfg->vehicleType?->name }}</button>
                    @endif
                </form>
            </div>
        @endforeach
    </div>

    <!-- Katalog Jasa per Jenis Kendaraan -->
    <div class="bms-card mt-8 overflow-hidden">
        <div class="border-b border-slate-200 px-6 py-4">
            <h2 class="text-base font-semibold text-slate-900">Master Katalog Jasa Servis</h2>
            <p class="text-xs text-slate-500">Fondasi daftar jasa per jenis kendaraan untuk modul Estimasi & Work Order pada Phase 2.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Kode</th>
                        <th class="bms-th">Nama Jasa</th>
                        <th class="bms-th">Jenis Kendaraan</th>
                        <th class="bms-th">Durasi Standar</th>
                        <th class="bms-th">Harga Dasar</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($serviceCatalog as $svc)
                        <tr>
                            <td class="bms-td text-xs font-mono">{{ $svc->code }}</td>
                            <td class="bms-td font-medium">{{ $svc->name }}</td>
                            <td class="bms-td text-xs">{{ $svc->vehicleType?->name }}</td>
                            <td class="bms-td text-xs">{{ $svc->standard_duration_minutes }} menit</td>
                            <td class="bms-td text-xs font-semibold">{{ Format::rupiah($svc->base_price) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-6"><x-ui.empty-state title="Belum ada katalog jasa" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if (auth()->user()?->hasPermissionTo('vehicle_types.manage'))
        <x-ui.modal name="create-service-catalog" title="Tambah Item Katalog Jasa">
            <form method="POST" action="{{ route('vehicle-types.services.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="bms-label">Jenis Kendaraan *</label>
                        <select name="vehicle_type_id" class="bms-select">
                            @foreach ($configurations as $cfg)
                                <option value="{{ $cfg->vehicle_type_id }}">{{ $cfg->vehicleType?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Kode Jasa *</label>
                        <input type="text" name="code" required class="bms-input" placeholder="SRV-MBL-02">
                    </div>
                </div>
                <div>
                    <label class="bms-label">Nama Jasa *</label>
                    <input type="text" name="name" required class="bms-input" placeholder="Ganti Kampas Rem & Spooring">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="bms-label">Durasi Standar (Menit) *</label>
                        <x-ui.number-input name="standard_duration_minutes" value="60" suffix="menit" :required="true" />
                    </div>
                    <div>
                        <label class="bms-label">Harga Dasar (Rp) *</label>
                        <x-ui.number-input name="base_price" value="150000" mode="currency" :required="true" />
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Jasa</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
