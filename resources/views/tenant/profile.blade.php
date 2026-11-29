<x-layouts.app title="Data & Profil Bengkel">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Data Bengkel']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Profil & Identitas Bengkel</h1>
        <p class="text-sm text-slate-500">Pengaturan identitas resmi, tarif PPN default, zona waktu, logo privat, dan sakelar integrasi aplikasi kendaraan.</p>
    </div>

    <div class="bms-card p-6 max-w-4xl">
        <form method="POST" action="{{ route('workshop.profile.update') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="flex items-center gap-4 border-b border-slate-100 pb-5">
                @if ($tenant->logo)
                    <img src="{{ route('tenant.files.stream', $tenant->logo) }}" alt="Logo Bengkel" class="h-16 w-16 rounded-xl border border-slate-200 object-cover">
                @else
                    <div class="flex h-16 w-16 items-center justify-center rounded-xl bg-indigo-50 text-lg font-bold text-indigo-700">
                        {{ strtoupper(substr($tenant->name, 0, 2)) }}
                    </div>
                @endif
                <div>
                    <label class="bms-label">Logo Bengkel (Penyimpanan Privat Terisolasi)</label>
                    <input type="file" name="logo" accept=".jpg,.jpeg,.png,.webp" class="text-xs text-slate-600">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="bms-label">Nama Bengkel *</label>
                    <input type="text" name="name" value="{{ old('name', $tenant->name) }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Nama Badan Usaha</label>
                    <input type="text" name="business_name" value="{{ old('business_name', $tenant->business_name) }}" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Nama Pemilik *</label>
                    <input type="text" name="owner_name" value="{{ old('owner_name', $tenant->owner_name) }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">NPWP</label>
                    <input type="text" name="npwp" value="{{ old('npwp', $tenant->npwp) }}" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Email Resmi *</label>
                    <input type="email" name="email" value="{{ old('email', $tenant->email) }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Nomor Telepon</label>
                    <input type="text" name="phone" value="{{ old('phone', $tenant->phone) }}" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Nomor WhatsApp Operasional</label>
                    <input type="text" name="whatsapp_number" value="{{ old('whatsapp_number', $tenant->whatsapp_number) }}" class="bms-input" placeholder="62812xxxxxxx">
                </div>
                <div>
                    <label class="bms-label">Tarif PPN Default (%) *</label>
                    <x-ui.number-input name="tax_percentage" :value="$tenant->tax_percentage" mode="decimal" suffix="%" :required="true" />
                </div>
                <div>
                    <label class="bms-label">Zona Waktu Default *</label>
                    <select name="timezone" class="bms-select">
                        @foreach (['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'] as $tz => $lbl)
                            <option value="{{ $tz }}" @selected(old('timezone', $tenant->timezone) === $tz)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center pt-6">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="vehicle_integration_enabled" value="0">
                        <input type="checkbox" name="vehicle_integration_enabled" value="1" @checked(old('vehicle_integration_enabled', $tenant->vehicle_integration_enabled)) class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                        <span>Aktifkan Integrasi Aplikasi Kendaraan</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="bms-label">Alamat Lengkap</label>
                <textarea name="address" rows="3" class="bms-input">{{ old('address', $tenant->address) }}</textarea>
            </div>

            @if (auth()->user()?->hasPermissionTo('tenant_profile.update'))
                <div class="pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Profil Bengkel</button>
                </div>
            @endif
        </form>
    </div>
</x-layouts.app>
