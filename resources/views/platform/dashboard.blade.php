@php use App\Support\Format; @endphp
<x-layouts.app title="Dashboard Super Admin Platform">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Dashboard Super Admin Platform</h1>
            <p class="text-sm text-slate-500">Pemantauan menyeluruh tenant bengkel, cabang, pengguna, dan langganan SaaS.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('platform.tenants.index') }}" class="bms-btn-primary">Kelola Tenant</a>
            <a href="{{ route('platform.plans.index') }}" class="bms-btn-secondary">Paket Langganan</a>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <x-ui.stat-card label="Total Tenant" :value="$stats['total_tenants']" tone="indigo" />
        <x-ui.stat-card label="Tenant Aktif" :value="$stats['active_tenants']" tone="emerald" />
        <x-ui.stat-card label="Tenant Pending" :value="$stats['pending_tenants']" tone="amber" />
        <x-ui.stat-card label="Tenant Suspended" :value="$stats['suspended_tenants']" tone="rose" />
        <x-ui.stat-card label="Total Cabang" :value="$stats['total_branches']" tone="sky" />
        <x-ui.stat-card label="Total Pengguna" :value="$stats['total_users']" tone="indigo" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="bms-card xl:col-span-2 overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Daftar Tenant Terbaru</h2>
                <a href="{{ route('platform.tenants.index') }}" class="text-xs font-medium text-indigo-600 hover:underline">Lihat semua</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead>
                        <tr>
                            <th class="bms-th">Bengkel</th>
                            <th class="bms-th">Pemilik</th>
                            <th class="bms-th">Cabang / User</th>
                            <th class="bms-th">Paket & Langganan</th>
                            <th class="bms-th">Status</th>
                            <th class="bms-th text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($recentTenants as $t)
                            <tr>
                                <td class="bms-td">
                                    <div class="font-semibold text-slate-900">{{ $t->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $t->code }} • {{ $t->email }}</div>
                                </td>
                                <td class="bms-td">{{ $t->owner_name }}</td>
                                <td class="bms-td">{{ $t->branches_count }} cabang • {{ $t->users_count }} user</td>
                                <td class="bms-td">
                                    <div class="text-xs font-medium">{{ $t->currentSubscription?->plan?->name ?? '-' }}</div>
                                    @if ($t->currentSubscription)
                                        <x-ui.badge :variant="$t->currentSubscription->status">{{ strtoupper($t->currentSubscription->status) }}</x-ui.badge>
                                    @endif
                                </td>
                                <td class="bms-td"><x-ui.badge :variant="$t->status">{{ $t->statusEnum()->label() }}</x-ui.badge></td>
                                <td class="bms-td text-right">
                                    <a href="{{ route('platform.tenants.show', $t) }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada tenant terdaftar" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bms-card overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Jejak Audit Platform Terbaru</h2>
                <a href="{{ route('platform.audit-logs.index') }}" class="text-xs font-medium text-indigo-600 hover:underline">Semua</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($recentLogs as $log)
                    <div class="px-6 py-3.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-800">{{ $log->action }}</span>
                            <span class="text-slate-400">{{ Format::tanggalWaktu($log->created_at) }}</span>
                        </div>
                        <div class="mt-0.5 text-slate-500">
                            {{ $log->user?->name ?? 'Sistem' }}
                            @if ($log->tenant) • {{ $log->tenant->name }} @endif
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-xs text-slate-500">Belum ada aktivitas tercatat.</div>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
