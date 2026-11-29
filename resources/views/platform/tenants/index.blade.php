@php use App\Support\Format; @endphp
<x-layouts.app title="Kelola Tenant Bengkel">
    <x-ui.breadcrumb :items="[['label' => 'Platform', 'url' => route('platform.dashboard')], ['label' => 'Kelola Tenant']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Daftar Tenant Bengkel</h1>
            <p class="text-sm text-slate-500">Registrasi bengkel baru, pantau status operasional, dan kelola aktivasi langganan.</p>
        </div>
        <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-tenant')" class="bms-btn-primary">
            + Daftarkan Tenant Baru
        </button>
    </div>

    <!-- Filter & Search -->
    <form method="GET" action="{{ route('platform.tenants.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="bms-label">Pencarian</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama bengkel, kode, pemilik, email..." class="bms-input">
        </div>
        <div class="w-48">
            <label class="bms-label">Status Tenant</label>
            <select name="status" class="bms-select">
                <option value="">Semua Status</option>
                @foreach (['active' => 'Aktif', 'pending' => 'Pending', 'suspended' => 'Suspended', 'expired' => 'Kedaluwarsa'] as $val => $lbl)
                    <option value="{{ $val }}" @selected(request('status') === $val)>{{ $lbl }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="bms-btn-secondary">Terapkan Filter</button>
        @if (request()->hasAny(['q', 'status']))
            <a href="{{ route('platform.tenants.index') }}" class="bms-btn-secondary">Reset</a>
        @endif
    </form>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Identitas Bengkel</th>
                        <th class="bms-th">Owner & Kontak</th>
                        <th class="bms-th">Skala</th>
                        <th class="bms-th">Langganan</th>
                        <th class="bms-th">Status Tenant</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($tenants as $t)
                        <tr>
                            <td class="bms-td">
                                <div class="font-semibold text-slate-900">{{ $t->name }}</div>
                                <div class="text-xs text-slate-500">{{ $t->code }} • {{ $t->slug }}</div>
                            </td>
                            <td class="bms-td">
                                <div>{{ $t->owner_name }}</div>
                                <div class="text-xs text-slate-500">{{ $t->email }}</div>
                            </td>
                            <td class="bms-td text-xs">{{ $t->branches_count }} Cabang • {{ $t->users_count }} User</td>
                            <td class="bms-td">
                                <div class="text-xs font-medium">{{ $t->currentSubscription?->plan?->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500">Berakhir: {{ Format::tanggal($t->currentSubscription?->ends_at) }}</div>
                            </td>
                            <td class="bms-td"><x-ui.badge :variant="$t->status">{{ $t->statusEnum()->label() }}</x-ui.badge></td>
                            <td class="bms-td text-right">
                                <a href="{{ route('platform.tenants.show', $t) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Kelola</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Tidak ada tenant ditemukan" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $tenants->links() }}</div>
    </div>

    <!-- Modal Create Tenant -->
    <x-ui.modal name="create-tenant" title="Registrasi Tenant Bengkel Baru" maxWidth="max-w-2xl">
        <form method="POST" action="{{ route('platform.tenants.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="bms-label">Nama Bengkel *</label>
                    <input type="text" name="name" required class="bms-input" placeholder="Bengkel Prima Auto">
                </div>
                <div>
                    <label class="bms-label">Nama Badan Usaha</label>
                    <input type="text" name="business_name" class="bms-input" placeholder="PT Prima Otomotif">
                </div>
                <div>
                    <label class="bms-label">Nama Pemilik (Owner) *</label>
                    <input type="text" name="owner_name" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Email Login Owner *</label>
                    <input type="email" name="owner_email" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Password Awal Owner *</label>
                    <input type="password" name="owner_password" required class="bms-input" placeholder="Min. 8 karakter">
                </div>
                <div>
                    <label class="bms-label">Email Kontak Bengkel *</label>
                    <input type="email" name="email" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Telepon / WhatsApp</label>
                    <input type="text" name="phone" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Kota Cabang Utama</label>
                    <input type="text" name="city" value="Jakarta" class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Paket Langganan Awal</label>
                    <select name="subscription_plan_id" class="bms-select">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }} ({{ Format::rupiah($plan->price) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="bms-label">Status Langganan Awal</label>
                    <select name="subscription_status" class="bms-select">
                        <option value="trial">Masa Trial</option>
                        <option value="active">Langsung Aktif</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="bms-label">Alamat Bengkel</label>
                <textarea name="address" rows="2" class="bms-input"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="submit" class="bms-btn-primary">Buat Tenant & Cabang Utama</button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
