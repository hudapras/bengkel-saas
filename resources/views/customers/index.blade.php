<x-layouts.app title="Data Pelanggan">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Pelanggan']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Master Data Pelanggan</h1>
            <p class="text-sm text-slate-500">Kelola pelanggan perorangan dan perusahaan armada secara terisolasi dalam bengkel Anda.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('customers.export') }}" class="bms-btn-secondary">Ekspor CSV</a>
            @can('create', App\Models\Customer::class)
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-customer')" class="bms-btn-primary">+ Tambah Pelanggan</button>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('customers.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="bms-label">Cari Pelanggan</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama pelanggan, nomor telepon, atau kode..." class="bms-input">
        </div>
        <div class="w-48">
            <label class="bms-label">Jenis Pelanggan</label>
            <select name="customer_type" class="bms-select">
                <option value="">Semua Jenis</option>
                <option value="individual" @selected(request('customer_type') === 'individual')>Perorangan (Individual)</option>
                <option value="company" @selected(request('customer_type') === 'company')>Perusahaan (Company)</option>
            </select>
        </div>
        <button type="submit" class="bms-btn-secondary">Cari</button>
    </form>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Kode & Nama</th>
                        <th class="bms-th">Jenis</th>
                        <th class="bms-th">Telepon / Email</th>
                        <th class="bms-th">Kota</th>
                        <th class="bms-th">Kendaraan</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($customers as $c)
                        <tr>
                            <td class="bms-td">
                                <div class="font-semibold text-slate-900">{{ $c->name }}</div>
                                <div class="text-xs text-slate-500">{{ $c->customer_code }}</div>
                            </td>
                            <td class="bms-td text-xs">
                                <x-ui.badge :variant="$c->customer_type === 'company' ? 'info' : 'neutral'">
                                    {{ $c->customer_type === 'company' ? 'Perusahaan' : 'Perorangan' }}
                                </x-ui.badge>
                            </td>
                            <td class="bms-td text-xs">
                                <div>{{ $c->phone }}</div>
                                <div class="text-slate-400">{{ $c->email ?? '-' }}</div>
                            </td>
                            <td class="bms-td text-xs">{{ $c->city ?? '-' }}</td>
                            <td class="bms-td text-xs font-medium">{{ $c->vehicles_count }} unit</td>
                            <td class="bms-td"><x-ui.badge :variant="$c->status">{{ $c->status === 'active' ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
                            <td class="bms-td text-right">
                                <a href="{{ route('customers.show', $c) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-6"><x-ui.empty-state title="Belum ada pelanggan terdaftar" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $customers->links() }}</div>
    </div>

    @can('create', App\Models\Customer::class)
        <x-ui.modal name="create-customer" title="Tambah Pelanggan Baru" maxWidth="max-w-xl">
            <form method="POST" action="{{ route('customers.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Jenis Pelanggan *</label>
                        <select name="customer_type" class="bms-select">
                            <option value="individual">Perorangan (Individual)</option>
                            <option value="company">Perusahaan / Armada (Company)</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Nomor Telepon *</label>
                        <input type="text" name="phone" required class="bms-input" placeholder="0812xxxxxxxx">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Nama Lengkap / Nama Perusahaan *</label>
                        <input type="text" name="name" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Email</label>
                        <input type="email" name="email" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Kota</label>
                        <input type="text" name="city" class="bms-input">
                    </div>
                </div>
                <div>
                    <label class="bms-label">Alamat</label>
                    <textarea name="address" rows="2" class="bms-input"></textarea>
                </div>
                <div>
                    <label class="bms-label">Catatan</label>
                    <textarea name="notes" rows="2" class="bms-input"></textarea>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Pelanggan</button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
