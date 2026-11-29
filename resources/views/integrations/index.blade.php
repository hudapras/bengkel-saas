@php
    use App\Support\Format;
    $ind = $monitoring['indicators'] ?? [];
@endphp
<x-layouts.app title="Monitoring Pilot, Integrasi & Rekonsiliasi">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Pusat Pemantauan Operasional Pilot, Integrasi & Rekonsiliasi</h1>
            <p class="mt-1 text-sm text-slate-500">Memantau 11 indikator kesehatan sistem, antrean outbox riwayat servis, webhook pembayaran, selisih stok, keseimbangan invoice, dan aktivitas login tanpa mengekspos data rahasia.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.badge :variant="($ind['stock_ledger_discrepancies_count'] ?? 0) === 0 ? 'active' : 'danger'">
                Selisih Stok: {{ $ind['stock_ledger_discrepancies_count'] ?? 0 }}
            </x-ui.badge>
            <x-ui.badge :variant="($ind['unbalanced_invoices_count'] ?? 0) === 0 ? 'active' : 'danger'">
                Invoice Tidak Seimbang: {{ $ind['unbalanced_invoices_count'] ?? 0 }}
            </x-ui.badge>
            <x-ui.badge :variant="$failedJobsCount === 0 ? 'active' : 'danger'">
                Queue Gagal: {{ $failedJobsCount }}
            </x-ui.badge>
        </div>
    </div>

    <!-- 11 Indikator Kesehatan Pilot (Phase 3 Section 9) -->
    <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <x-ui.stat-card label="Sinkron Riwayat Servis" :value="(string) ($ind['service_history_synced_count'] ?? 0)" :subtext="'Tertunda: '.($ind['pending_integrations_count'] ?? 0).' • Gagal: '.($ind['service_history_failed_count'] ?? 0)" />
        <x-ui.stat-card label="Webhook Gagal / Invalid" :value="(string) ($ind['failed_webhooks_count'] ?? 0)" subtext="Signature ditolak / error" />
        <x-ui.stat-card label="Pembayaran Bermasalah" :value="(string) ($ind['problematic_payments_count'] ?? 0)" :subtext="'Gagal Unggah Foto: '.($ind['photo_upload_failures_count'] ?? 0)" />
        <x-ui.stat-card label="Error Aplikasi / API" :value="(string) ($ind['app_and_api_errors_recent_count'] ?? 0)" :subtext="'Opname Menunggu Approval: '.($ind['pending_opname_approvals_count'] ?? 0)" />
    </div>

    <div class="bms-card mb-6 p-6 space-y-4">
        <h2 class="text-base font-semibold text-slate-900">Outbox Pengiriman Riwayat Servis ke Aplikasi Kendaraan</h2>
        <div class="overflow-x-auto rounded-2xl border border-white/80">
            <table class="min-w-full divide-y divide-white/70 text-xs">
                <thead>
                    <tr>
                        <th class="bms-th">Work Order & Plat</th>
                        <th class="bms-th">External Vehicle ID</th>
                        <th class="bms-th">Status</th>
                        <th class="bms-th">Percobaan</th>
                        <th class="bms-th">Pesan Terakhir</th>
                        <th class="bms-th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/50">
                    @forelse ($outboxes as $ob)
                        <tr>
                            <td class="bms-td font-semibold text-slate-900">{{ $ob->workOrder?->wo_number ?? '-' }} ({{ $ob->vehicle?->plate_number ?? '-' }})</td>
                            <td class="bms-td font-mono text-[11px]">{{ $ob->external_vehicle_id }}</td>
                            <td class="bms-td">
                                <x-ui.badge :variant="$ob->status === 'synced' ? 'active' : ($ob->status === 'failed' ? 'danger' : 'warning')">
                                    {{ strtoupper($ob->status) }}
                                </x-ui.badge>
                            </td>
                            <td class="bms-td">{{ $ob->attempts }} / {{ $ob->max_attempts }}</td>
                            <td class="bms-td text-slate-600">{{ $ob->last_error ?? ($ob->synced_at ? 'Tersinkron '.Format::tanggalWaktu($ob->synced_at) : '-') }}</td>
                            <td class="bms-td text-right">
                                @if ($ob->status !== 'synced' && auth()->user()?->hasPermissionTo('integrations.manage'))
                                    <form method="POST" action="{{ route('integrations.outbox.retry', $ob) }}">
                                        @csrf
                                        <button type="submit" class="bms-btn-secondary !py-1 !px-2.5 !text-xs">Kirim Ulang</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-slate-500">Belum ada antrean outbox riwayat servis.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="bms-card p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-900">Log Inbound Webhook Payment Gateway Sandbox</h2>
            <div class="overflow-x-auto rounded-2xl border border-white/80">
                <table class="min-w-full divide-y divide-white/70 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">Waktu</th>
                            <th class="bms-th">Event / Tx ID</th>
                            <th class="bms-th">HMAC</th>
                            <th class="bms-th">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/50">
                        @forelse ($webhookLogs as $wh)
                            <tr>
                                <td class="bms-td">{{ Format::tanggalWaktu($wh->received_at) }}</td>
                                <td class="bms-td font-mono text-[11px]">{{ $wh->webhook_event_id ?? $wh->provider_transaction_id ?? '-' }}</td>
                                <td class="bms-td">
                                    <x-ui.badge :variant="$wh->signature_valid ? 'active' : 'danger'">
                                        {{ $wh->signature_valid ? 'VALID' : 'INVALID' }}
                                    </x-ui.badge>
                                </td>
                                <td class="bms-td font-semibold">{{ $wh->processing_status }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-slate-500">Belum ada trafik webhook tercatat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bms-card p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-900">Pemantauan Aktivitas Login & Keamanan Sesi</h2>
            <div class="overflow-x-auto rounded-2xl border border-white/80">
                <table class="min-w-full divide-y divide-white/70 text-xs">
                    <thead>
                        <tr>
                            <th class="bms-th">Aksi</th>
                            <th class="bms-th">Alamat IP</th>
                            <th class="bms-th">Waktu</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/50">
                        @forelse ($monitoring['login_activity'] ?? [] as $act)
                            <tr>
                                <td class="bms-td">
                                    <x-ui.badge :variant="$act['action'] === 'auth.login' ? 'active' : ($act['action'] === 'auth.logout' ? 'neutral' : 'danger')">
                                        {{ $act['action'] }}
                                    </x-ui.badge>
                                </td>
                                <td class="bms-td font-mono text-[11px]">{{ $act['ip_address'] ?? '-' }}</td>
                                <td class="bms-td text-slate-500">{{ $act['created_at'] ? Format::tanggalWaktu(\Carbon\Carbon::parse($act['created_at'])) : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="p-6 text-center text-slate-500">Belum ada aktivitas login tercatat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.app>
