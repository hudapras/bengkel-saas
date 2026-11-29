@php use App\Support\Format; @endphp
<x-layouts.app title="Manajemen Pengguna">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Pengguna']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Pengguna & Undangan Staf</h1>
            <p class="text-sm text-slate-500">Atur akun pengguna, penugasan role, akses cabang, dan undangan email bertautan token.</p>
        </div>
        @can('create', App\Models\User::class)
            <div class="flex gap-2">
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'invite-user')" class="bms-btn-secondary">Kirim Undangan</button>
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-user')" class="bms-btn-primary">+ Tambah Pengguna</button>
            </div>
        @endcan
    </div>

    <form method="GET" action="{{ route('users.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label class="bms-label">Pencarian</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, email, atau nomor telepon..." class="bms-input">
        </div>
        <div class="w-48">
            <label class="bms-label">Filter Role</label>
            <select name="role" class="bms-select">
                <option value="">Semua Role</option>
                @foreach ($roles as $r)
                    <option value="{{ $r->slug }}" @selected(request('role') === $r->slug)>{{ $r->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="w-48">
            <label class="bms-label">Filter Cabang</label>
            <select name="branch_id" class="bms-select">
                <option value="">Semua Cabang</option>
                @foreach ($branches as $b)
                    <option value="{{ $b->id }}" @selected((int) request('branch_id') === $b->id)>{{ $b->name }}</option>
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
                        <th class="bms-th">Nama & Email</th>
                        <th class="bms-th">Role</th>
                        <th class="bms-th">Cabang Ditugaskan</th>
                        <th class="bms-th">Login Terakhir</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $u)
                        <tr>
                            <td class="bms-td">
                                <div class="font-semibold text-slate-900">{{ $u->name }}</div>
                                <div class="text-xs text-slate-500">{{ $u->email }}</div>
                            </td>
                            <td class="bms-td text-xs font-medium">{{ $u->primaryRole()?->name ?? '-' }}</td>
                            <td class="bms-td text-xs">
                                {{ $u->branches->pluck('branch_code')->join(', ') ?: ($u->isOwner() ? 'Seluruh Cabang' : '-') }}
                            </td>
                            <td class="bms-td text-xs text-slate-500">{{ Format::tanggalWaktu($u->last_login_at) }}</td>
                            <td class="bms-td"><x-ui.badge :variant="$u->status">{{ strtoupper($u->status) }}</x-ui.badge></td>
                            <td class="bms-td text-right">
                                <a href="{{ route('users.show', $u->id) }}" class="bms-btn-secondary !py-1.5 !px-3 !text-xs">Kelola</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Tidak ada pengguna ditemukan" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $users->links() }}</div>
    </div>

    @if ($pendingInvitations->isNotEmpty())
        <div class="bms-card mt-6 overflow-hidden">
            <div class="border-b border-slate-200 px-6 py-4 text-sm font-semibold text-slate-900">Undangan Menunggu Konfirmasi</div>
            <div class="divide-y divide-slate-100">
                @foreach ($pendingInvitations as $inv)
                    <div class="flex items-center justify-between px-6 py-3 text-xs">
                        <div>
                            <span class="font-semibold text-slate-900">{{ $inv->name }}</span> ({{ $inv->email }}) • Role: {{ $inv->role?->name }}
                        </div>
                        <span class="text-slate-500">Kedaluwarsa: {{ Format::tanggalWaktu($inv->expires_at) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @can('create', App\Models\User::class)
        <!-- Modal Create User -->
        <x-ui.modal name="create-user" title="Tambah Pengguna Baru" maxWidth="max-w-xl">
            <form method="POST" action="{{ route('users.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Nama Lengkap *</label>
                        <input type="text" name="name" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Email *</label>
                        <input type="email" name="email" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Nomor Telepon</label>
                        <input type="text" name="phone" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Kata Sandi Awal *</label>
                        <input type="password" name="password" required class="bms-input" placeholder="Min. 8 karakter">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="bms-label">Pilih Role *</label>
                        <select name="role_id" required class="bms-select">
                            @foreach ($roles as $r)
                                <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="bms-label">Penugasan Cabang</label>
                    <div class="grid grid-cols-2 gap-2 rounded-lg border border-slate-200 p-3 text-xs">
                        @foreach ($branches as $b)
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" @checked($b->is_default) class="rounded border-slate-300 text-indigo-600">
                                <span>{{ $b->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Pengguna</button>
                </div>
            </form>
        </x-ui.modal>

        <!-- Modal Invite User -->
        <x-ui.modal name="invite-user" title="Undang Pengguna via Tautan Email">
            <form method="POST" action="{{ route('users.invite') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="bms-label">Nama Calon Pengguna *</label>
                    <input type="text" name="name" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Alamat Email *</label>
                    <input type="email" name="email" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Role yang Diberikan *</label>
                    <select name="role_id" required class="bms-select">
                        @foreach ($roles as $r)
                            <option value="{{ $r->id }}">{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="bms-label">Penugasan Cabang *</label>
                    <div class="grid grid-cols-2 gap-2 rounded-lg border border-slate-200 p-3 text-xs">
                        @foreach ($branches as $b)
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" @checked($b->is_default) class="rounded border-slate-300 text-indigo-600">
                                <span>{{ $b->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Kirim Tautan Undangan</button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
