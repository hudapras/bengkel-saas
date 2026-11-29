<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Services\Booking\BookingService;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\Pilot\PilotBackupRestoreService;
use App\Services\Pilot\PilotMigrationService;
use App\Services\Pilot\PilotReconciliationService;
use App\Services\Reminder\ServiceReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bookings:expire-overdue-dp', function (BookingService $bookingService): void {
    $count = $bookingService->expireOverdueDpBookings();
    $this->info("Berhasil memproses {$count} booking DP kedaluwarsa.");
})->purpose('Lepas otomatis slot booking DP lewat batas waktu (kecuali yang menunggu verifikasi manual)');

Artisan::command('integrations:process-outbox', function (VehicleIntegrationService $integrationService): void {
    $count = $integrationService->processDueOutboxes();
    $this->info("Berhasil mengantrekan {$count} item outbox riwayat servis jatuh tempo.");
})->purpose('Memproses pengiriman ulang outbox riwayat servis kendaraan yang jatuh tempo');

Artisan::command('reminders:process-due {--tenant= : Opsional slug tenant spesifik}', function (ServiceReminderService $reminderService): int {
    $tenantId = null;
    if ($slug = $this->option('tenant')) {
        $tenantId = Tenant::withoutGlobalScopes()->where('slug', (string) $slug)->value('id');
    }
    $stats = $reminderService->processDueReminders($tenantId);
    $this->info("Pengingat diperiksa: {$stats['checked']} | Jatuh tempo: {$stats['marked_due']} | Terkirim: {$stats['sent']} | Opt-out: {$stats['skipped_consent']} | Gagal: {$stats['failed']}");

    return SymfonyCommand::SUCCESS;
})->purpose('Memproses pengingat servis kendaraan yang jatuh tempo tanpa pengiriman ganda');

Artisan::command('ops:heartbeat', function (): int {
    Cache::put('bms:scheduler:last_heartbeat_at', now()->toIso8601String(), now()->addHours(24));
    $this->info('Scheduler heartbeat diperbarui: '.now()->toIso8601String());

    return SymfonyCommand::SUCCESS;
})->purpose('Mencatat detak jantung scheduler untuk monitoring ketersediaan cron');

Schedule::command('ops:heartbeat')->everyMinute();
Schedule::command('bookings:expire-overdue-dp')->everyFiveMinutes();
Schedule::command('integrations:process-outbox')->everyFiveMinutes();
Schedule::command('reminders:process-due')->hourly();
Schedule::command('pilot:backup')->dailyAt('02:00');

Artisan::command(
    'pilot:backup {--tenant= : Opsional slug tenant spesifik} {--retention-days=14 : Masa retensi arsip backup dalam hari}',
    function (PilotBackupRestoreService $backupService): int {
        $tenantSlug = $this->option('tenant') ? (string) $this->option('tenant') : null;
        $retentionDays = max(1, (int) ($this->option('retention-days') ?: 14));
        $res = $backupService->createBackup($tenantSlug);
        $pruned = $backupService->pruneExpiredBackups($retentionDays);

        $this->info("Arsip backup utuh tersimpan di storage privat: {$res['path']} (SHA-256: ".substr($res['payload_checksum'], 0, 16)."..., Berkas: {$res['files_count']}, Durasi: {$res['duration_ms']}ms, Arsip Lama Dipangkas: {$pruned})");

        return SymfonyCommand::SUCCESS;
    }
)->purpose('Membuat arsip backup logis utuh + retensi otomatis (baris tabel + berkas privat + checksum SHA-256) di penyimpanan privat');

Artisan::command(
    'pilot:restore {path : Path arsip backup pada storage privat atau absolut} {--verify-only : Hanya verifikasi checksum & skema tanpa memodifikasi database} {--force : Konfirmasi eksekusi restore ke database}',
    function (PilotBackupRestoreService $backupService): int {
        $path = (string) $this->argument('path');

        if ((bool) $this->option('verify-only')) {
            $ver = $backupService->verifyBackup($path);
            $this->info("Verifikasi backup {$ver['backup_id']} VALID | Cakupan: {$ver['scope']} | Baris: {$ver['total_rows']} | Berkas: {$ver['files_count']}");

            return SymfonyCommand::SUCCESS;
        }

        $res = $backupService->restoreBackup($path, (bool) $this->option('force'));
        $this->info("Restore backup {$res['backup_id']} BERHASIL | Baris dipulihkan: {$res['restored_rows']} | Berkas dipulihkan: {$res['restored_files']}");

        return SymfonyCommand::SUCCESS;
    }
)->purpose('Memverifikasi keutuhan atau memulihkan (restore) arsip backup Pilot secara atomik');

// =========================================================================
// PHASE 3 — PILOT DATA MIGRATION, ROLLBACK, RECONCILIATION & READINESS CLI
// =========================================================================
Artisan::command(
    'pilot:migrate {tenant : Slug tenant bengkel} {entity : customers|vehicles|spareparts|suppliers|opening_balances} {file : Path berkas CSV} {--commit : Simpan permanen ke database} {--dry-run : Mode simulasi validasi tanpa menyimpan} {--force : Izinkan impor ulang berkas dengan checksum sama}',
    function (PilotMigrationService $migrationService): int {
        $tenantSlug = (string) $this->argument('tenant');
        $entity = (string) $this->argument('entity');
        $file = (string) $this->argument('file');
        $isCommit = (bool) $this->option('commit');
        $dryRun = ! $isCommit || (bool) $this->option('dry-run');

        $tenant = Tenant::withoutGlobalScopes()->where('slug', $tenantSlug)->first();
        if (! $tenant) {
            $this->error("Tenant '{$tenantSlug}' tidak ditemukan.");

            return SymfonyCommand::FAILURE;
        }

        $parsed = $migrationService->parseCsvFile($file);
        $result = $migrationService->executeMigration(
            tenant: $tenant,
            entityType: $entity,
            rows: $parsed['rows'],
            sourceLabel: basename($file),
            sourceChecksum: $parsed['checksum'],
            dryRun: $dryRun,
            allowDuplicateChecksum: (bool) $this->option('force'),
        );

        $this->info("Batch UUID: {$result['batch_uuid']} | Mode: {$result['mode']} | Entitas: {$result['entity_type']}");
        $this->line("Total Baris: {$result['total_rows']} | Valid/Impor: {$result['valid_or_imported_count']} | Error: {$result['error_count']} | Cek Manual: {$result['manual_review_count']}");

        foreach ($result['errors'] as $err) {
            $this->warn("  [ERROR Baris {$err['line']}] {$err['reason']}");
        }
        foreach ($result['manual_reviews'] as $rev) {
            $this->comment("  [MANUAL REVIEW Baris {$rev['line']}] {$rev['reason']}");
        }

        return $result['error_count'] > 0 && $isCommit ? SymfonyCommand::FAILURE : SymfonyCommand::SUCCESS;
    }
)->purpose('Menjalankan validasi Dry-Run atau Commit migrasi data CSV Pilot secara aman dan idempoten');

Artisan::command(
    'pilot:rollback-migration {batch_uuid : UUID batch migrasi master}',
    function (PilotMigrationService $migrationService): int {
        $res = $migrationService->rollbackBatch((string) $this->argument('batch_uuid'));
        $this->info("Batch {$res['batch_uuid']} berhasil di-rollback ({$res['reverted_count']} baris dibatalkan; audit log tetap terjaga).");

        return SymfonyCommand::SUCCESS;
    }
)->purpose('Membatalkan (rollback) batch migrasi data master Pilot secara aman');

Artisan::command(
    'pilot:reconcile {tenant : Slug tenant bengkel} {--branch= : Kode cabang opsional} {--type=all : all|stock|invoices}',
    function (PilotReconciliationService $reconciliationService): int {
        $tenantSlug = (string) $this->argument('tenant');
        $tenant = Tenant::withoutGlobalScopes()->where('slug', $tenantSlug)->first();
        if (! $tenant) {
            $this->error("Tenant '{$tenantSlug}' tidak ditemukan.");

            return SymfonyCommand::FAILURE;
        }

        $branchId = null;
        if ($branchCode = $this->option('branch')) {
            $branchId = Branch::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('branch_code', strtoupper((string) $branchCode))
                ->value('id');
        }

        $type = (string) $this->option('type');
        $ok = true;

        if (in_array($type, ['all', 'stock'], true)) {
            $stock = $reconciliationService->reconcileStock($tenant->id, $branchId);
            $this->info("[REKONSILIASI STOK] Status: {$stock['status']} | SKU Diperiksa: {$stock['total_sku_branch_checked']} | Selisih: {$stock['discrepancy_count']}");
            if ($stock['status'] !== 'PASS') {
                $ok = false;
            }
        }

        if (in_array($type, ['all', 'invoices'], true)) {
            $inv = $reconciliationService->reconcileInvoices($tenant->id, $branchId);
            $this->info("[REKONSILIASI INVOICE] Status: {$inv['status']} | Invoice Diperiksa: {$inv['invoices_checked']} | Tidak Seimbang: {$inv['unbalanced_count']}");
            if ($inv['status'] !== 'PASS') {
                $ok = false;
            }
        }

        return $ok ? SymfonyCommand::SUCCESS : SymfonyCommand::FAILURE;
    }
)->purpose('Merekonsiliasi saldo stok gudang terhadap mutasi kartu stok dan persamaan akuntansi invoice/DP/pembayaran');

Artisan::command(
    'pilot:readiness-audit {tenant : Slug tenant bengkel}',
    function (PilotReconciliationService $reconciliationService): int {
        $tenantSlug = (string) $this->argument('tenant');
        $tenant = Tenant::withoutGlobalScopes()->where('slug', $tenantSlug)->first();
        if (! $tenant) {
            $this->error("Tenant '{$tenantSlug}' tidak ditemukan.");

            return SymfonyCommand::FAILURE;
        }

        $audit = $reconciliationService->evaluateTechnicalPilotReadiness($tenant);
        $this->info("Verdict Kesiapan Teknis Pilot [{$audit['tenant_slug']}]: {$audit['technical_verdict']}");
        foreach ($audit['checks'] as $checkKey => $status) {
            $this->line(" - {$checkKey}: {$status}");
        }

        return $audit['technical_verdict'] === 'READY FOR PILOT'
            ? SymfonyCommand::SUCCESS
            : SymfonyCommand::FAILURE;
    }
)->purpose('Mengevaluasi kesiapan teknis Phase 3 Pilot untuk sebuah tenant bengkel');
