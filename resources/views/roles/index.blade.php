<x-layouts.app title="Role & Permission">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Role & Permission']]" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Konfigurasi Role & Hak Akses (RBAC)</h1>
            <p class="text-sm text-slate-500">Sesuaikan izin akses granular untuk masing-masing jabatan operasional bengkel Anda.</p>
        </div>
        @can('create', App\Models\Role::class)
            <button type="button" x-data x-on:click="$dispatch('open-modal', 'create-role')" class="bms-btn-primary">+ Buat Role Kustom</button>
        @endcan
    </div>

    <div class="space-y-6">
        @foreach ($roles as $role)
            <div class="bms-card p-6">
                <form method="POST" action="{{ route('roles.update', $role->id) }}">
                    @csrf
                    @method('PUT')
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 mb-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-slate-900">{{ $role->name }}</h2>
                                <span class="text-xs text-slate-400">({{ $role->slug }})</span>
                                @if ($role->is_system)
                                    <x-ui.badge variant="info">Role Standar</x-ui.badge>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $role->description }} • Dipakai oleh {{ $role->users_count }} pengguna</p>
                        </div>

                        @if ($role->slug !== 'owner' && auth()->user()?->can('update', $role))
                            <button type="submit" class="bms-btn-primary !py-1.5 !px-3.5 !text-xs">Simpan Permission</button>
                        @endif
                    </div>

                    @php $activeSlugs = $role->permissions->pluck('slug')->all(); @endphp
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($permissionsByModule as $module => $perms)
                            <div class="rounded-lg border border-slate-200 p-3.5">
                                <div class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-600">{{ str_replace('_', ' ', $module) }}</div>
                                <div class="space-y-1.5">
                                    @foreach ($perms as $perm)
                                        <label class="flex items-start gap-2 text-xs text-slate-700">
                                            <input
                                                type="checkbox"
                                                name="permissions[]"
                                                value="{{ $perm->slug }}"
                                                @checked($role->slug === 'owner' || in_array($perm->slug, $activeSlugs, true))
                                                @disabled($role->slug === 'owner' || !auth()->user()?->can('update', $role))
                                                class="mt-0.5 rounded border-slate-300 text-indigo-600"
                                            >
                                            <span>{{ $perm->name }} <span class="text-slate-400">({{ $perm->slug }})</span></span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </form>
            </div>
        @endforeach
    </div>

    @can('create', App\Models\Role::class)
        <x-ui.modal name="create-role" title="Tambah Role Kustom Bengkel">
            <form method="POST" action="{{ route('roles.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="bms-label">Nama Role *</label>
                    <input type="text" name="name" required class="bms-input" placeholder="Kepala Mekanik">
                </div>
                <div>
                    <label class="bms-label">Deskripsi</label>
                    <input type="text" name="description" class="bms-input">
                </div>
                <div class="flex justify-end pt-2">
                    <button type="submit" class="bms-btn-primary">Buat Role</button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
