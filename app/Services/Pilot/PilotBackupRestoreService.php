<?php

namespace App\Services\Pilot;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SystemBackupRun;
use App\Models\Tenant;
use App\Models\TenantFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PilotBackupRestoreService
{
    /**
     * Daftar tabel framework sementara yang tidak disertakan dalam arsip data bisnis.
     *
     * @var list<string>
     */
    private const EXCLUDED_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'sessions',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
        'personal_access_tokens',
        'system_backup_runs',
    ];

    /**
     * Tabel referensi sistem global (platform-level) yang tidak dihapus saat restore satu tenant.
     *
     * @var list<string>
     */
    private const GLOBAL_SYSTEM_TABLES = [
        'permissions',
        'vehicle_types',
        'subscription_plans',
    ];

    /**
     * Membuat arsip backup logis utuh (seluruh baris tabel + berkas privat base64 + checksum SHA-256).
     *
     * @return array<string, mixed>
     */
    public function createBackup(?string $tenantSlug = null): array
    {
        $disk = (string) config('bms.private_disk', 'local');
        $timestamp = now()->format('Ymd_His');

        $tenant = null;
        $scope = 'all-tenants';
        if ($tenantSlug !== null && trim($tenantSlug) !== '') {
            $tenant = Tenant::withoutGlobalScopes()->where('slug', trim($tenantSlug))->first();
            if (! $tenant) {
                throw ValidationException::withMessages([
                    'tenant' => ["Tenant '{$tenantSlug}' tidak ditemukan untuk proses backup."],
                ]);
            }
            $scope = $tenant->slug;
        }

        $allTables = $this->discoverBusinessTables();
        $tablesData = [];
        $tableCounts = [];

        $branchIds = $tenant
            ? Branch::withoutGlobalScopes()->where('tenant_id', $tenant->id)->pluck('id')->all()
            : [];
        $roleIds = $tenant
            ? Role::withoutGlobalScopes()->where('tenant_id', $tenant->id)->pluck('id')->all()
            : [];
        $subIds = $tenant
            ? Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->pluck('id')->all()
            : [];

        foreach ($allTables as $table) {
            if ($tenant !== null && in_array($table, self::GLOBAL_SYSTEM_TABLES, true)) {
                continue;
            }

            $rows = $this->extractRowsForTable($table, $tenant?->id, $branchIds, $roleIds, $subIds);
            $tablesData[$table] = $rows;
            $tableCounts[$table] = count($rows);
        }

        $filesQuery = TenantFile::withoutGlobalScopes()->orderBy('id');
        if ($tenant !== null) {
            $filesQuery->where('tenant_id', $tenant->id);
        }

        $filesData = [];
        foreach ($filesQuery->get() as $tf) {
            $fileDisk = $tf->disk ?: $disk;
            if (Storage::disk($fileDisk)->exists($tf->path)) {
                $rawBytes = (string) Storage::disk($fileDisk)->get($tf->path);
                $filesData[] = [
                    'disk' => $fileDisk,
                    'path' => $tf->path,
                    'sha256' => hash('sha256', $rawBytes),
                    'content_base64' => base64_encode($rawBytes),
                ];
            }
        }

        $payloadToSign = [
            'scope' => $scope,
            'tenant_id' => $tenant?->id,
            'tables' => $tablesData,
            'files' => $filesData,
        ];
        $payloadChecksum = hash('sha256', (string) json_encode($payloadToSign, JSON_UNESCAPED_SLASHES));

        $archive = [
            'backup_id' => 'BKP-'.$timestamp,
            'format_version' => '1.0',
            'scope' => $scope,
            'tenant_id' => $tenant?->id,
            'created_at' => now()->toIso8601String(),
            'database' => config('database.connections.mysql.database'),
            'table_row_counts' => $tableCounts,
            'files_count' => count($filesData),
            'payload_checksum' => $payloadChecksum,
            'tables' => $tablesData,
            'files' => $filesData,
        ];

        $startedAt = now();
        $t0 = microtime(true);
        $backupId = 'BKP-'.$timestamp;

        try {
            $json = (string) json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $path = "backups/pilot-backup-{$scope}-{$timestamp}.json";
            Storage::disk($disk)->put($path, $json);

            $durationMs = (int) round((microtime(true) - $t0) * 1000);
            $totalRows = array_sum($tableCounts);

            if (Schema::hasTable('system_backup_runs')) {
                SystemBackupRun::query()->create([
                    'backup_id' => $archive['backup_id'],
                    'scope' => $scope,
                    'storage_disk' => $disk,
                    'storage_path' => $path,
                    'status' => 'success',
                    'size_bytes' => strlen($json),
                    'total_rows' => $totalRows,
                    'files_count' => count($filesData),
                    'payload_checksum' => $payloadChecksum,
                    'duration_ms' => $durationMs,
                    'started_at' => $startedAt,
                    'finished_at' => now(),
                ]);
            }

            return [
                'backup_id' => $archive['backup_id'],
                'scope' => $scope,
                'path' => $path,
                'payload_checksum' => $payloadChecksum,
                'table_row_counts' => $tableCounts,
                'total_rows' => $totalRows,
                'files_count' => count($filesData),
                'size_bytes' => strlen($json),
                'duration_ms' => $durationMs,
            ];
        } catch (Throwable $e) {
            if (Schema::hasTable('system_backup_runs')) {
                SystemBackupRun::query()->create([
                    'backup_id' => $backupId,
                    'scope' => $scope,
                    'storage_disk' => $disk,
                    'status' => 'failed',
                    'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                    'error_message' => $e->getMessage(),
                    'started_at' => $startedAt,
                    'finished_at' => now(),
                ]);
            }

            Log::critical('[BMS-BACKUP-FAILED] Pembuatan arsip backup gagal.', [
                'backup_id' => $backupId,
                'scope' => $scope,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Memangkas arsip backup lama melebihi masa retensi sambil selalu mempertahankan minimal 1 arsip terbaru.
     */
    public function pruneExpiredBackups(int $retentionDays = 14): int
    {
        $disk = (string) config('bms.private_disk', 'local');
        $files = Storage::disk($disk)->files('backups');
        if (count($files) <= 1) {
            return 0;
        }

        usort($files, fn (string $a, string $b) => Storage::disk($disk)->lastModified($b) <=> Storage::disk($disk)->lastModified($a));

        $cutoff = now()->subDays(max(1, $retentionDays))->getTimestamp();
        $pruned = 0;

        foreach (array_slice($files, 1) as $file) {
            if (Storage::disk($disk)->lastModified($file) < $cutoff) {
                Storage::disk($disk)->delete($file);
                $pruned++;
            }
        }

        return $pruned;
    }

    /**
     * Memverifikasi keutuhan berkas backup, kecocokan checksum SHA-256 anti-manipulasi, dan kesiapan skema tabel.
     *
     * @return array<string, mixed>
     */
    public function verifyBackup(string $backupPath): array
    {
        $archive = $this->readArchive($backupPath);

        foreach (['backup_id', 'scope', 'payload_checksum', 'tables', 'files'] as $requiredKey) {
            if (! array_key_exists($requiredKey, $archive)) {
                throw ValidationException::withMessages([
                    'backup' => ["Struktur arsip backup tidak valid (atribut '{$requiredKey}' hilang)."],
                ]);
            }
        }

        $recomputed = hash('sha256', (string) json_encode([
            'scope' => $archive['scope'],
            'tenant_id' => $archive['tenant_id'] ?? null,
            'tables' => $archive['tables'],
            'files' => $archive['files'],
        ], JSON_UNESCAPED_SLASHES));

        if (! hash_equals((string) $archive['payload_checksum'], $recomputed)) {
            throw ValidationException::withMessages([
                'checksum' => ['Checksum SHA-256 arsip backup tidak cocok (berkas rusak atau telah dimodifikasi). Proses restore dibatalkan.'],
            ]);
        }

        foreach (array_keys($archive['tables']) as $table) {
            if (! Schema::hasTable($table)) {
                throw ValidationException::withMessages([
                    'schema' => ["Tabel '{$table}' pada arsip backup tidak ditemukan di skema database tujuan."],
                ]);
            }
        }

        return [
            'valid' => true,
            'backup_id' => $archive['backup_id'],
            'scope' => $archive['scope'],
            'tenant_id' => $archive['tenant_id'] ?? null,
            'tables_count' => count($archive['tables']),
            'total_rows' => array_sum(array_map('count', $archive['tables'])),
            'files_count' => count($archive['files']),
            'payload_checksum' => $archive['payload_checksum'],
        ];
    }

    /**
     * Memulihkan (restore) data tabel bisnis & berkas privat dari arsip backup yang telah terverifikasi checksum-nya.
     *
     * @return array<string, mixed>
     */
    public function restoreBackup(string $backupPath, bool $force = false): array
    {
        if (! $force) {
            throw ValidationException::withMessages([
                'force' => ['Pemulihan backup memerlukan opsi --force untuk mencegah penimpaan data secara tidak sengaja.'],
            ]);
        }

        if (app()->isProduction() && ! config('bms.allow_cli_restore_in_production', false)) {
            throw ValidationException::withMessages([
                'environment' => ['Eksekusi restore otomatis diblokir pada mode production tanpa izin konfigurasi eksplisit.'],
            ]);
        }

        $verified = $this->verifyBackup($backupPath);
        $archive = $this->readArchive($backupPath);
        $tenantId = isset($archive['tenant_id']) ? (int) $archive['tenant_id'] : null;
        $tables = $archive['tables'];
        $files = $archive['files'];

        $restoredRows = 0;

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($tables, $tenantId, &$restoredRows): void {
                if ($tenantId !== null) {
                    $existingBranchIds = DB::table('branches')->where('tenant_id', $tenantId)->pluck('id')->all();
                    $existingRoleIds = DB::table('roles')->where('tenant_id', $tenantId)->pluck('id')->all();
                    $existingSubIds = DB::table('subscriptions')->where('tenant_id', $tenantId)->pluck('id')->all();

                    foreach (array_reverse(array_keys($tables)) as $table) {
                        $this->deleteScopedRowsForTable($table, $tenantId, $existingBranchIds, $existingRoleIds, $existingSubIds);
                    }
                } else {
                    foreach (array_reverse(array_keys($tables)) as $table) {
                        DB::table($table)->delete();
                    }
                }

                foreach ($tables as $table => $rows) {
                    if ($rows === []) {
                        continue;
                    }
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                        $restoredRows += count($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $defaultDisk = (string) config('bms.private_disk', 'local');
        $restoredFiles = 0;
        foreach ($files as $fileEntry) {
            $targetDisk = $fileEntry['disk'] ?: $defaultDisk;
            $decoded = base64_decode((string) $fileEntry['content_base64'], true);
            if ($decoded === false || ! hash_equals((string) $fileEntry['sha256'], hash('sha256', $decoded))) {
                throw ValidationException::withMessages([
                    'file_checksum' => ["Integritas berkas '{$fileEntry['path']}' gagal diverifikasi saat restore."],
                ]);
            }
            Storage::disk($targetDisk)->put((string) $fileEntry['path'], $decoded);
            $restoredFiles++;
        }

        return [
            'restored' => true,
            'backup_id' => $verified['backup_id'],
            'scope' => $verified['scope'],
            'restored_rows' => $restoredRows,
            'restored_files' => $restoredFiles,
        ];
    }

    /**
     * @return list<string>
     */
    private function discoverBusinessTables(): array
    {
        $rawTables = DB::select('SHOW TABLES');
        $names = [];
        foreach ($rawTables as $t) {
            $name = (string) array_values((array) $t)[0];
            if (! in_array($name, self::EXCLUDED_TABLES, true)) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names;
    }

    /**
     * @param  list<int>  $branchIds
     * @param  list<int>  $roleIds
     * @param  list<int>  $subIds
     * @return list<array<string, mixed>>
     */
    private function extractRowsForTable(string $table, ?int $tenantId, array $branchIds, array $roleIds, array $subIds): array
    {
        $query = DB::table($table);

        if ($tenantId !== null) {
            if ($table === 'tenants') {
                $query->where('id', $tenantId);
            } elseif (Schema::hasColumn($table, 'tenant_id')) {
                $query->where('tenant_id', $tenantId);
            } elseif ($table === 'branch_user') {
                if ($branchIds === []) {
                    return [];
                }
                $query->whereIn('branch_id', $branchIds);
            } elseif ($table === 'permission_role') {
                if ($roleIds === []) {
                    return [];
                }
                $query->whereIn('role_id', $roleIds);
            } elseif ($table === 'subscription_branch_items') {
                if ($subIds === []) {
                    return [];
                }
                $query->whereIn('subscription_id', $subIds);
            } else {
                return [];
            }
        }

        if (Schema::hasColumn($table, 'id')) {
            $query->orderBy('id');
        }

        return $query->get()->map(fn ($r) => (array) $r)->all();
    }

    /**
     * @param  list<int>  $branchIds
     * @param  list<int>  $roleIds
     * @param  list<int>  $subIds
     */
    private function deleteScopedRowsForTable(string $table, int $tenantId, array $branchIds, array $roleIds, array $subIds): void
    {
        if ($table === 'tenants') {
            DB::table('tenants')->where('id', $tenantId)->delete();
        } elseif (Schema::hasColumn($table, 'tenant_id')) {
            DB::table($table)->where('tenant_id', $tenantId)->delete();
        } elseif ($table === 'branch_user' && $branchIds !== []) {
            DB::table('branch_user')->whereIn('branch_id', $branchIds)->delete();
        } elseif ($table === 'permission_role' && $roleIds !== []) {
            DB::table('permission_role')->whereIn('role_id', $roleIds)->delete();
        } elseif ($table === 'subscription_branch_items' && $subIds !== []) {
            DB::table('subscription_branch_items')->whereIn('subscription_id', $subIds)->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readArchive(string $backupPath): array
    {
        $disk = (string) config('bms.private_disk', 'local');
        $raw = null;

        if (Storage::disk($disk)->exists($backupPath)) {
            $raw = (string) Storage::disk($disk)->get($backupPath);
        } elseif (is_file($backupPath) && is_readable($backupPath)) {
            $raw = (string) file_get_contents($backupPath);
        }

        if ($raw === null || trim($raw) === '') {
            throw ValidationException::withMessages([
                'backup' => ["Berkas arsip backup tidak ditemukan: {$backupPath}"],
            ]);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'backup' => ['Format JSON arsip backup rusak atau tidak dapat dibaca.'],
            ]);
        }

        return $decoded;
    }
}
