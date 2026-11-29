<x-layouts.app :title="'Pengguna: '.$targetUser->name">
    <x-ui.breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Pengguna', 'url' => route('users.index')],
        ['label' => $targetUser->name],
    ]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-bold text-slate-900">{{ $targetUser->name }}</h1>
                <x-ui.badge :variant="$targetUser->status">{{ strtoupper($targetUser->status) }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">{{ $targetUser->email }} • Role: {{ $targetUser->primaryRole()?->name }}</p>
        </div>

        @can('delete', $targetUser)
            @if ($targetUser->status === 'active')
                <form method="POST" action="{{ route('users.deactivate', $targetUser->id) }}" data-confirm="Nonaktifkan akses login pengguna ini? Riwayat aktivitas tetap tersimpan.">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="bms-btn-danger">Nonaktifkan Pengguna</button>
                </form>
            @endif
        @endcan
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="bms-card p-6 lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Ubah Profil, Role & Penugasan Cabang</h2>
            <form method="POST" action="{{ route('users.update', $targetUser->id) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="bms-label">Nama Lengkap *</label>
                        <input type="text" name="name" value="{{ old('name', $targetUser->name) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Email *</label>
                        <input type="email" name="email" value="{{ old('email', $targetUser->email) }}" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Telepon</label>
                        <input type="text" name="phone" value="{{ old('phone', $targetUser->phone) }}" class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Status Akun</label>
                        <select name="status" class="bms-select">
                            <option value="active" @selected($targetUser->status === 'active')>Aktif</option>
                            <option value="inactive" @selected($targetUser->status === 'inactive')>Nonaktif</option>
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Role Pengguna *</label>
                        <select name="role_id" class="bms-select">
                            @foreach ($roles as $r)
                                <option value="{{ $r->id }}" @selected($targetUser->primaryRole()?->id === $r->id)>{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="bms-label">Cabang Default</label>
                        <select name="default_branch_id" class="bms-select">
                            @foreach ($branches as $b)
                                <option value="{{ $b->id }}" @selected($targetUser->default_branch_id === $b->id)>{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @php $assignedIds = $targetUser->branches->pluck('id')->all(); @endphp
                <div>
                    <label class="bms-label">Cabang yang Diizinkan Diakses</label>
                    <div class="grid grid-cols-2 gap-2 rounded-lg border border-slate-200 p-3 text-xs">
                        @foreach ($branches as $b)
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" @checked(in_array($b->id, $assignedIds, true)) class="rounded border-slate-300 text-indigo-600">
                                <span>{{ $b->name }} ({{ $b->branch_code }})</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                @can('update', $targetUser)
                    <div class="pt-2">
                        <button type="submit" class="bms-btn-primary">Simpan Perubahan Pengguna</button>
                    </div>
                @endcan
            </form>
        </div>

        @can('update', $targetUser)
            <div class="bms-card p-6">
                <h2 class="text-base font-semibold text-slate-900 mb-4">Reset Kata Sandi</h2>
                <form method="POST" action="{{ route('users.reset-password', $targetUser->id) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="bms-label">Kata Sandi Baru *</label>
                        <input type="password" name="new_password" required class="bms-input">
                    </div>
                    <div>
                        <label class="bms-label">Konfirmasi Kata Sandi Baru *</label>
                        <input type="password" name="new_password_confirmation" required class="bms-input">
                    </div>
                    <button type="submit" class="bms-btn-secondary w-full">Atur Ulang Kata Sandi</button>
                </form>
            </div>
        @endcan
    </div>
</x-layouts.app>
