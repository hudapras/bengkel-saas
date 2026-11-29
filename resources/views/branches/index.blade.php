<x-layouts.app title="Manajemen Cabang">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Cabang']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Cabang Bengkel</h1>
            <p class="text-sm text-slate-500">Kelola jaringan cabang, kapasitas slot servis per jam, zona waktu, dan status operasional.</p>
        </div>
        @can('create', App\Models\Branch::class)
            <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-branch')" class="bms-btn-primary">+ Tambah Cabang</button>
        @endcan
    </div>

    <form method="GET" action="{{ route('branches.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label class="bms-label">Cari Cabang</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama cabang, kode, atau kota..." class="bms-input">
        </div>
        <div class="w-44">
            <label class="bms-label">Status</label>
            <select name="status" class="bms-select">
                <option value="">Semua Status</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
        </div>
        <button type="submit" class="bms-btn-secondary">Filter</button>
    </form>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Kode & Nama Cabang</th>
                        <th class="bms-th">Kota / Zona Waktu</th>
                        <th class="bms-th">Kontak</th>
                        <th class="bms-th">Pengguna</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($branches as $branch)
                        <tr>
                            <td class="bms-td">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-slate-900">{{ $branch->name }}</span>
                                    @if ($branch->is_default)
                                        <x-ui.badge variant="info">Utama</x-ui.badge>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500">Kode: {{ $branch->branch_code }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <div>{{ $branch->city ?? '-' }}, {{ $branch->province ?? '-' }}</div>
                                <div class="text-slate-400">{{ $branch->timezone }}</div>
                            </td>
                            <td class="bms-td text-xs">{{ $branch->phone ?? '-' }}</td>
                            <td class="bms-td text-xs">{{ $branch->users_count }} staf</td>
                            <td class="bms-td"><x-ui.badge :variant="$branch->status">{{ $branch->status === 'active' ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
                            <td class="bms-td text-right">
                                <a href="{{ route('branches.show', $branch) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail & Ubah</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada cabang" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $branches->links() }}</div>
    </div>

    @can('create', App\Models\Branch::class)
        <x-ui.modal name="create-branch" title="Tambah Cabang Baru" maxWidth="max-w-2xl">
            <form method="POST" action="{{ route('branches.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Kode Cabang *</label>
                        <input type="text" name="branch_code" required class="bms-input" placeholder="SBY-TMR">
                    </div>
                    <div>
                        <label class="bms-label">Nama Cabang *</label>
                        <input type="text" name="name" required class="bms-input" placeholder="Cabang Surabaya Timur">
                    </div>
                    <div>
                        <label class="bms-label">Telepon</label>
                        <input type="text" name="phone" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Email Cabang</label>
                        <input type="email" name="email" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Kota</label>
                        <input type="text" name="city" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Provinsi</label>
                        <input type="text" name="province" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Zona Waktu</label>
                        <select name="timezone" class="bms-select">
                            <option value="Asia/Jakarta">WIB (Asia/Jakarta)</option>
                            <option value="Asia/Makassar">WITA (Asia/Makassar)</option>
                            <option value="Asia/Jayapura">WIT (Asia/Jayapura)</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Kapasitas Slot / Jam</label>
                        <x-ui.number-input name="slot_capacity_per_hour" value="4" suffix="unit/jam" />
                    </div>
                </div>
                <div>
                    <label class="bms-label">Alamat Lengkap</label>
                    <textarea name="address" rows="2" class="bms-input"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="is_default" value="1" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                    <span>Jadikan sebagai cabang default utama</span>
                </label>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Cabang</button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
