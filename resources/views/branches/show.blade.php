<x-layouts.app :title="'Cabang: '.$branch->name">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Cabang', 'url' => route('branches.index')],
        ['label' => $branch->name],
    ]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $branch->name }}</h1>
                <x-ui.badge :variant="$branch->status">{{ $branch->status === 'active' ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                @if ($branch->is_default)
                    <x-ui.badge variant="info">Cabang Default</x-ui.badge>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-500">Kode Cabang: {{ $branch->branch_code }} • Zona Waktu: {{ $branch->timezone }}</p>
        </div>

        @can('update', $branch)
            <form method="POST" action="{{ route('branches.status', $branch) }}" data-confirm="Ubah status aktif cabang ini?">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $branch->status === 'active' ? 'inactive' : 'active' }}">
                <button type="submit" class="{{ $branch->status === 'active' ? 'bms-btn-danger' : 'bms-btn-primary' }}">
                    {{ $branch->status === 'active' ? 'Nonaktifkan Cabang' : 'Aktifkan Cabang' }}
                </button>
            </form>
        @endcan
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="bms-card p-6 lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Pengaturan Detail Cabang</h2>
            <form method="POST" action="{{ route('branches.update', $branch) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Kode Cabang *</label>
                        <input type="text" name="branch_code" value="{{ old('branch_code', $branch->branch_code) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Nama Cabang *</label>
                        <input type="text" name="name" value="{{ old('name', $branch->name) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Telepon</label>
                        <input type="text" name="phone" value="{{ old('phone', $branch->phone) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Email</label>
                        <input type="email" name="email" value="{{ old('email', $branch->email) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Kota</label>
                        <input type="text" name="city" value="{{ old('city', $branch->city) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Provinsi</label>
                        <input type="text" name="province" value="{{ old('province', $branch->province) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Kode Pos</label>
                        <input type="text" name="postal_code" value="{{ old('postal_code', $branch->postal_code) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Zona Waktu</label>
                        <select name="timezone" class="bms-select">
                            @foreach (['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'] as $tz => $lbl)
                                <option value="{{ $tz }}" @selected(old('timezone', $branch->timezone) === $tz)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="bms-label">Alamat Cabang</label>
                    <textarea name="address" rows="2" class="bms-input">{{ old('address', $branch->address) }}</textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="is_default" value="1" @checked($branch->is_default) class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                    <span>Tetapkan sebagai cabang utama (default)</span>
                </label>
                @can('update', $branch)
                    <div class="pt-2">
                        <button type="submit" class="bms-btn-primary">Simpan Perubahan Cabang</button>
                    </div>
                @endcan
            </form>
        </div>

        <div class="bms-card p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Pengguna Ditugaskan ({{ $branch->users->count() }})</h2>
            <div class="space-y-2.5">
                @forelse ($branch->users as $u)
                    <div class="rounded-lg border border-slate-200 p-3 text-xs">
                        <div class="font-semibold text-slate-900">{{ $u->name }}</div>
                        <div class="text-slate-500">{{ $u->email }} • {{ $u->primaryRole()?->name }}</div>
                    </div>
                @empty
                    <div class="text-xs text-slate-500">Belum ada staf yang ditugaskan khusus ke cabang ini.</div>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
