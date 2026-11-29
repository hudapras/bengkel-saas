<x-layouts.app title="Monitoring Kesehatan & Operasional Platform">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Monitoring & Observability Platform (Phase 5D)</h1>
            <p class="mt-1 text-sm text-slate-500">Pemantauan ketersediaan layanan, latensi, queue, scheduler, webhook, backup, serta alert kritis yang dapat ditindaklanjuti.</p>
        </div>
        <x-ui.badge :variant="$snapshot['health']['status'] === 'ok' ? 'active' : 'danger'">
            STATUS: {{ strtoupper($snapshot['health']['status']) }}
        </x-ui.badge>
    </div>

    @if (! empty($snapshot['alerts']))
        <div class="mb-6 space-y-2">
            @foreach ($snapshot['alerts'] as $al)
                <div class="rounded-2xl border {{ $al['severity'] === 'CRITICAL' ? 'border-rose-300 bg-rose-50/85 text-rose-900' : 'border-amber-300 bg-amber-50/85 text-amber-900' }} px-4 py-3 text-xs flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-bold">[{{ $al['severity'] }}] {{ $al['code'] }}</span> — {{ $al['message'] }}
                    </div>
                    <span class="font-mono text-[11px] opacity-80">Runbook: {{ $al['runbook'] }}</span>
                </div>
            @endforeach
        </div>
    @else
        <div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 text-xs font-semibold text-emerald-800">
            Tidak ada alert kritis aktif saat ini.
        </div>
    @endif

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Database Ping" :value="($snapshot['health']['checks']['database_latency_ms'] ?? '-').' ms'" :subtext="'Status: '.strtoupper($snapshot['health']['checks']['database'])" />
        <x-ui.stat-card label="HTTP 5xx Error Rate" :value="$snapshot['http']['error_rate_pct'].'%'" :subtext="$snapshot['http']['requests_current_hour'].' req jam ini • Lambat >2s: '.$snapshot['http']['slow_requests_gt_2s']" />
        <x-ui.stat-card label="Queue Backlog / Failed" :value="$snapshot['queue']['backlog_count'].' / '.$snapshot['queue']['failed_jobs_count']" :subtext="'Driver: '.$snapshot['queue']['connection']" />
        <x-ui.stat-card label="Status Backup Terakhir" :value="strtoupper((string) $snapshot['backup']['latest_status'])" :subtext="'RPO <= '.$snapshot['backup']['rpo_target_hours'].'j • RTO <= '.$snapshot['backup']['rto_target_hours'].'j'" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 text-xs">
        <div class="bms-card p-6 space-y-2">
            <h2 class="text-sm font-bold text-slate-900">Integrasi, Webhook, & Scheduler</h2>
            <div class="flex justify-between"><span>Scheduler Heartbeat Terakhir:</span><strong>{{ $snapshot['scheduler']['last_heartbeat_at'] ?? 'Belum tercatat' }}</strong></div>
            <div class="flex justify-between"><span>Driver Aplikasi Kendaraan:</span><strong>{{ strtoupper($snapshot['vehicle_integration']['driver']) }}</strong></div>
            <div class="flex justify-between"><span>Outbox Pending / Dead-Letter:</span><strong>{{ $snapshot['vehicle_integration']['outbox_pending_or_retry'] }} / {{ $snapshot['vehicle_integration']['outbox_dead_letter'] }}</strong></div>
            <div class="flex justify-between"><span>Webhook Ditolak 24 Jam (PG / WA):</span><strong>{{ $snapshot['webhooks']['rejected_payment_webhooks_24h'] }} / {{ $snapshot['webhooks']['rejected_whatsapp_webhooks_24h'] }}</strong></div>
        </div>

        <div class="bms-card p-6 space-y-2">
            <h2 class="text-sm font-bold text-slate-900">Kapasitas Memori, Storage, & Provider</h2>
            <div class="flex justify-between"><span>Memori PHP (Aktual / Puncak):</span><strong>{{ $snapshot['resources']['php_memory_usage_mb'] }} MB / {{ $snapshot['resources']['php_memory_peak_mb'] }} MB</strong></div>
            <div class="flex justify-between"><span>Disk Tersisa / Total:</span><strong>{{ $snapshot['resources']['storage_free_mb'] ?? '-' }} MB / {{ $snapshot['resources']['storage_total_mb'] ?? '-' }} MB ({{ $snapshot['resources']['storage_used_pct'] ?? '-' }}%)</strong></div>
            <div class="flex justify-between"><span>Mode Payment Gateway:</span><strong>{{ strtoupper($snapshot['external_providers']['payment_gateway_mode']) }}</strong></div>
            <div class="flex justify-between"><span>Tenant WA Production Approved:</span><strong>{{ $snapshot['external_providers']['whatsapp_production_approved_tenants'] }}</strong></div>
        </div>
    </div>
</x-layouts.app>
