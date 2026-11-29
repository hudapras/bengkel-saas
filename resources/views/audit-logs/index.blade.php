@php use App\Support\Format; @endphp
<x-layouts.app title="Audit Log Bengkel">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Audit Log']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Audit Log Aktivitas Bengkel</h1>
        <p class="text-sm text-slate-500">Rekam jejak seluruh perubahan sensitif dalam ruang lingkup bengkel Anda (tidak dapat diubah atau dihapus).</p>
    </div>

    <form method="GET" action="{{ route('audit-logs.index') }}" class="bms-card mb-5 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label class="bms-label">Cari Aksi / ID Entitas</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Contoh: vehicle.updated, user.role_changed..." class="bms-input">
        </div>
        <div class="w-48">
            <label class="bms-label">Modul</label>
            <select name="module" class="bms-select">
                <option value="">Semua Modul</option>
                @foreach (['auth', 'tenant_profile', 'branches', 'users', 'roles', 'customers', 'vehicles', 'vehicle_types', 'integrations'] as $mod)
                    <option value="{{ $mod }}" @selected(request('module') === $mod)>{{ $mod }}</option>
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
                        <th class="bms-th">Waktu</th>
                        <th class="bms-th">Pengguna</th>
                        <th class="bms-th">Cabang</th>
                        <th class="bms-th">Modul & Aksi</th>
                        <th class="bms-th">Ringkasan Perubahan</th>
                        <th class="bms-th">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="bms-td text-xs whitespace-nowrap">{{ Format::tanggalWaktu($log->created_at) }}</td>
                            <td class="bms-td text-xs">{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td class="bms-td text-xs">{{ $log->branch?->branch_code ?? '-' }}</td>
                            <td class="bms-td text-xs">
                                <div class="font-semibold text-slate-900">{{ $log->action }}</div>
                                <div class="text-slate-400">{{ $log->module }} #{{ $log->entity_id }}</div>
                            </td>
                            <td class="bms-td text-xs max-w-md">
                                @if ($log->new_values)
                                    <code class="block truncate rounded bg-slate-100 px-2 py-1 text-[11px] text-slate-700">{{ json_encode($log->new_values) }}</code>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="bms-td text-xs text-slate-500">{{ $log->ip_address ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada rekam jejak audit" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $logs->links() }}</div>
    </div>
</x-layouts.app>
