@php use App\Support\Format; @endphp
<x-layouts.app title="Audit Log Platform">
    <x-ui.breadcrumb :items="[['label' => 'Platform', 'url' => route('platform.dashboard')], ['label' => 'Audit Log Platform']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Rekam Jejak Audit Platform</h1>
        <p class="text-sm text-slate-500">Seluruh aktivitas sensitif platform dan tujuan akses tercatat secara immutable.</p>
    </div>

    <div class="bms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead>
                    <tr>
                        <th class="bms-th">Waktu</th>
                        <th class="bms-th">Aktor</th>
                        <th class="bms-th">Tenant Terkait</th>
                        <th class="bms-th">Modul & Aksi</th>
                        <th class="bms-th">Tujuan / Detail</th>
                        <th class="bms-th">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="bms-td text-xs whitespace-nowrap">{{ Format::tanggalWaktu($log->created_at) }}</td>
                            <td class="bms-td text-xs">{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td class="bms-td text-xs">{{ $log->tenant?->name ?? 'Platform Global' }}</td>
                            <td class="bms-td text-xs">
                                <span class="font-semibold text-slate-900">{{ $log->action }}</span>
                                <div class="text-slate-400">{{ $log->module }}</div>
                            </td>
                            <td class="bms-td text-xs max-w-md truncate">
                                {{ $log->purpose ?? json_encode($log->new_values) }}
                            </td>
                            <td class="bms-td text-xs text-slate-500">{{ $log->ip_address ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6"><x-ui.empty-state title="Belum ada log audit" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $logs->links() }}</div>
    </div>
</x-layouts.app>
