<?php

namespace App\Services\Observability;

use App\Models\IntegrationEvent;
use App\Models\IntegrationOutbox;
use App\Models\PaymentWebhookLog;
use App\Models\SystemBackupRun;
use App\Models\TenantWhatsAppSetting;
use App\Models\WhatsAppWebhookLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SystemObservabilityService
{
    /**
     * Endpoint health check publik yang aman — TIDAK membocorkan kredensial, host DB, versi server, maupun data tenant.
     *
     * @return array<string, mixed>
     */
    public function safeHealthCheck(): array
    {
        $dbOk = true;
        $dbLatencyMs = null;
        try {
            $t0 = microtime(true);
            DB::select('SELECT 1');
            $dbLatencyMs = (int) round((microtime(true) - $t0) * 1000);
        } catch (Throwable) {
            $dbOk = false;
        }

        $cacheOk = true;
        try {
            $key = 'bms:health:ping';
            Cache::put($key, 'ok', 10);
            $cacheOk = Cache::get($key) === 'ok';
        } catch (Throwable) {
            $cacheOk = false;
        }

        $storageOk = true;
        try {
            $disk = (string) config('bms.private_disk', 'local');
            $storageOk = Storage::disk($disk)->exists('') || is_writable(storage_path('app'));
        } catch (Throwable) {
            $storageOk = false;
        }

        $healthy = $dbOk && $cacheOk && $storageOk;

        return [
            'status' => $healthy ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'checks' => [
                'database' => $dbOk ? 'ok' : 'fail',
                'database_latency_ms' => $dbLatencyMs,
                'cache' => $cacheOk ? 'ok' : 'fail',
                'storage' => $storageOk ? 'ok' : 'fail',
            ],
        ];
    }

    /**
     * Snapshot metrik operasional & alert kritis untuk Super Admin Platform (Tahap D).
     *
     * @return array<string, mixed>
     */
    public function buildOperationalSnapshot(): array
    {
        $health = $this->safeHealthCheck();

        $bucket = 'bms:telemetry:'.now()->format('YmdH');
        $telemetry = Cache::get($bucket, [
            'requests_total' => 0,
            'errors_5xx' => 0,
            'slow_requests_gt_2s' => 0,
            'max_duration_ms' => 0,
        ]);
        $reqTotal = max(0, (int) ($telemetry['requests_total'] ?? 0));
        $err5xx = max(0, (int) ($telemetry['errors_5xx'] ?? 0));
        $errorRatePct = $reqTotal > 0 ? round(($err5xx / $reqTotal) * 100, 2) : 0.0;

        $queueBacklog = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;

        $lastHeartbeat = Cache::get('bms:scheduler:last_heartbeat_at');
        $heartbeatAgeMinutes = $lastHeartbeat ? (int) Carbon::parse((string) $lastHeartbeat)->diffInMinutes(now()) : null;

        $failedPaymentWebhooks = Schema::hasTable('payment_webhook_logs')
            ? PaymentWebhookLog::query()->where('processing_status', 'rejected_signature')->where('received_at', '>=', now()->subDay())->count()
            : 0;
        $failedWaWebhooks = Schema::hasTable('whatsapp_webhook_logs')
            ? WhatsAppWebhookLog::query()->where('processing_status', 'rejected_signature')->where('received_at', '>=', now()->subDay())->count()
            : 0;

        $outboxPending = Schema::hasTable('integration_outboxes')
            ? IntegrationOutbox::withoutGlobalScopes()->whereIn('status', ['pending', 'retry_scheduled'])->count()
            : 0;
        $outboxDead = Schema::hasTable('integration_outboxes')
            ? IntegrationOutbox::withoutGlobalScopes()->where('status', 'dead_letter')->count()
            : 0;
        $failedVehicleEvents = Schema::hasTable('integration_events')
            ? IntegrationEvent::withoutGlobalScopes()->where('status', 'failed')->count()
            : 0;

        $latestBackup = Schema::hasTable('system_backup_runs')
            ? SystemBackupRun::query()->latest('id')->first()
            : null;
        $backupAgeHours = $latestBackup?->finished_at
            ? round($latestBackup->finished_at->diffInMinutes(now()) / 60, 2)
            : null;

        $storageRoot = storage_path();
        $diskFreeMb = @disk_free_space($storageRoot) !== false ? round(((float) disk_free_space($storageRoot)) / 1048576, 1) : null;
        $diskTotalMb = @disk_total_space($storageRoot) !== false ? round(((float) disk_total_space($storageRoot)) / 1048576, 1) : null;
        $diskUsedPct = ($diskFreeMb !== null && $diskTotalMb !== null && $diskTotalMb > 0)
            ? round((($diskTotalMb - $diskFreeMb) / $diskTotalMb) * 100, 1)
            : null;

        $waProdCount = Schema::hasTable('tenant_whatsapp_settings')
            ? TenantWhatsAppSetting::withoutGlobalScopes()->where('is_production_approved', true)->count()
            : 0;

        $snapshot = [
            'generated_at' => now()->toIso8601String(),
            'health' => $health,
            'http' => [
                'requests_current_hour' => $reqTotal,
                'errors_5xx_current_hour' => $err5xx,
                'error_rate_pct' => $errorRatePct,
                'slow_requests_gt_2s' => (int) ($telemetry['slow_requests_gt_2s'] ?? 0),
                'max_duration_ms' => (int) ($telemetry['max_duration_ms'] ?? 0),
            ],
            'queue' => [
                'connection' => (string) config('queue.default'),
                'backlog_count' => $queueBacklog,
                'failed_jobs_count' => $failedJobs,
            ],
            'scheduler' => [
                'last_heartbeat_at' => $lastHeartbeat,
                'age_minutes' => $heartbeatAgeMinutes,
            ],
            'webhooks' => [
                'rejected_payment_webhooks_24h' => $failedPaymentWebhooks,
                'rejected_whatsapp_webhooks_24h' => $failedWaWebhooks,
            ],
            'vehicle_integration' => [
                'driver' => (string) config('bms.vehicle_integration.driver', 'mock'),
                'outbox_pending_or_retry' => $outboxPending,
                'outbox_dead_letter' => $outboxDead,
                'failed_events' => $failedVehicleEvents,
            ],
            'backup' => [
                'latest_backup_id' => $latestBackup?->backup_id,
                'latest_status' => $latestBackup?->status ?? 'never_run',
                'latest_finished_at' => $latestBackup?->finished_at?->toIso8601String(),
                'age_hours' => $backupAgeHours,
                'rpo_target_hours' => 24,
                'rto_target_hours' => 4,
            ],
            'resources' => [
                'php_memory_usage_mb' => round(memory_get_usage(true) / 1048576, 2),
                'php_memory_peak_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
                'cpu_load_avg' => function_exists('sys_getloadavg') ? sys_getloadavg() : null,
                'storage_free_mb' => $diskFreeMb,
                'storage_total_mb' => $diskTotalMb,
                'storage_used_pct' => $diskUsedPct,
            ],
            'external_providers' => [
                'payment_gateway_mode' => 'sandbox_gateway',
                'whatsapp_production_approved_tenants' => $waProdCount,
            ],
        ];

        $snapshot['alerts'] = $this->evaluateCriticalAlerts($snapshot);

        return $snapshot;
    }

    /**
     * Menghasilkan hanya alert kritis/bermakna yang dapat ditindaklanjuti (anti alert-fatigue).
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<array{severity: string, code: string, message: string, runbook: string}>
     */
    public function evaluateCriticalAlerts(array $snapshot): array
    {
        $alerts = [];

        if (($snapshot['health']['checks']['database'] ?? 'fail') !== 'ok') {
            $alerts[] = [
                'severity' => 'CRITICAL',
                'code' => 'DB_CONNECTION_DOWN',
                'message' => 'Koneksi database utama gagal merespons.',
                'runbook' => 'docs/PHASE_5_BACKUP_DR_RUNBOOK.md#runbook-1-database-failure',
            ];
        }

        if (($snapshot['queue']['failed_jobs_count'] ?? 0) > 0) {
            $alerts[] = [
                'severity' => 'HIGH',
                'code' => 'QUEUE_FAILED_JOBS',
                'message' => 'Terdapat '.$snapshot['queue']['failed_jobs_count'].' failed jobs pada antrean.',
                'runbook' => 'docs/PHASE_5_BACKUP_DR_RUNBOOK.md#runbook-3-queue-berhenti',
            ];
        }

        if (($snapshot['backup']['latest_status'] ?? 'never_run') === 'failed') {
            $alerts[] = [
                'severity' => 'CRITICAL',
                'code' => 'BACKUP_FAILED',
                'message' => 'Eksekusi backup otomatis terakhir mengalami kegagalan.',
                'runbook' => 'docs/PHASE_5_BACKUP_DR_RUNBOOK.md#runbook-1-database-failure',
            ];
        } elseif (($snapshot['backup']['age_hours'] ?? null) !== null && $snapshot['backup']['age_hours'] > 24) {
            $alerts[] = [
                'severity' => 'HIGH',
                'code' => 'BACKUP_RPO_BREACH',
                'message' => 'Backup terakhir melewati target RPO 24 jam (usia '.$snapshot['backup']['age_hours'].' jam).',
                'runbook' => 'docs/PHASE_5_BACKUP_DR_RUNBOOK.md#runbook-1-database-failure',
            ];
        }

        if (($snapshot['vehicle_integration']['outbox_dead_letter'] ?? 0) > 0) {
            $alerts[] = [
                'severity' => 'HIGH',
                'code' => 'VEHICLE_OUTBOX_DEAD_LETTER',
                'message' => 'Terdapat '.$snapshot['vehicle_integration']['outbox_dead_letter'].' outbox riwayat servis gagal permanen (dead letter).',
                'runbook' => 'docs/PHASE_5_BACKUP_DR_RUNBOOK.md#runbook-5-gangguan-aplikasi-kendaraan',
            ];
        }

        if (($snapshot['http']['error_rate_pct'] ?? 0) > 5.0 && ($snapshot['http']['requests_current_hour'] ?? 0) >= 20) {
            $alerts[] = [
                'severity' => 'CRITICAL',
                'code' => 'HIGH_HTTP_5XX_RATE',
                'message' => 'Rasio error HTTP 5xx mencapai '.$snapshot['http']['error_rate_pct'].'%.',
                'runbook' => 'docs/PHASE_5_OPERATIONAL_SUPPORT_MANUAL.md',
            ];
        }

        if (($snapshot['resources']['storage_used_pct'] ?? 0) >= 85.0) {
            $alerts[] = [
                'severity' => 'HIGH',
                'code' => 'STORAGE_CAPACITY_HIGH',
                'message' => 'Kapasitas disk storage telah terpakai '.$snapshot['resources']['storage_used_pct'].'%.',
                'runbook' => 'docs/PHASE_5_BACKUP_DR_RUNBOOK.md#runbook-2-storage-failure',
            ];
        }

        return $alerts;
    }
}
