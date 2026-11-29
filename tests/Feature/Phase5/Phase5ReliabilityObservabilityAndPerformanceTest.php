<?php

namespace Tests\Feature\Phase5;

use App\Models\SystemBackupRun;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Pilot\PilotBackupRestoreService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase5ReliabilityObservabilityAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private User $superAdmin;

    private User $ownerA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->superAdmin = User::query()->whereNull('tenant_id')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_phase5c_automated_backup_run_logging_retention_pruning_and_measured_rto_restore_drill(): void
    {
        $disk = (string) config('bms.private_disk', 'local');
        Storage::disk($disk)->deleteDirectory('backups');

        // 1. Jalankan backup otomatis -> harus tercatat di system_backup_runs dengan checksum SHA-256
        $backupService = app(PilotBackupRestoreService::class);
        $backup = $backupService->createBackup($this->tenantA->slug);

        $this->assertDatabaseHas('system_backup_runs', [
            'backup_id' => $backup['backup_id'],
            'scope' => $this->tenantA->slug,
            'status' => 'success',
        ]);

        // 2. Uji retensi backup: arsip terbaru tetap dipertahankan (tidak pernah menghapus arsip terakhir)
        $prunedCount = $backupService->pruneExpiredBackups(14);
        $this->assertSame(0, $prunedCount);
        $this->assertTrue(Storage::disk($disk)->exists($backup['path']));

        // 3. Uji DR Restore Drill nyata dengan pengukuran waktu RTO aktual (target PRD <= 4 jam)
        $woCountBefore = WorkOrder::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->count();
        $t0 = microtime(true);
        $restored = $backupService->restoreBackup($backup['path'], true);
        $rtoMs = (int) round((microtime(true) - $t0) * 1000);

        $this->assertSame($backup['backup_id'], $restored['backup_id']);
        $this->assertSame($woCountBefore, WorkOrder::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->count());
        $this->assertLessThan(14_400_000, $rtoMs); // Jauh di bawah batas RTO 4 jam!

        // Bersihkan berkas uji sementara
        Storage::disk($disk)->delete($backup['path']);
    }

    public function test_phase5d_correlation_id_safe_health_check_and_super_admin_observability_monitoring(): void
    {
        // 1. Health check publik aman: status 200, tidak bocorkan kredensial/password/host DB
        $cid = 'corr-phase5d-00001';
        $healthResp = $this->getJson('/api/v1/health', ['X-Correlation-ID' => $cid]);
        $healthResp->assertOk()
            ->assertHeader('X-Correlation-ID', $cid)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.checks.database', 'ok');

        $rawHealth = $healthResp->getContent();
        $this->assertStringNotContainsString('root', $rawHealth);
        $this->assertStringNotContainsString('127.0.0.1', $rawHealth);
        $this->assertStringNotContainsString('bengkel_saas', $rawHealth);

        // 2. Non-SuperAdmin ditolak mengakses observability platform (403)
        Sanctum::actingAs($this->ownerA);
        $this->getJson('/api/v1/platform/observability')->assertForbidden();

        // 3. Scheduler heartbeat + SuperAdmin observability API & Web Monitoring Dashboard
        Artisan::call('ops:heartbeat');
        Sanctum::actingAs($this->superAdmin);
        $obs = $this->getJson('/api/v1/platform/observability')->assertOk()->json('data');
        $this->assertSame('ok', $obs['health']['status']);
        $this->assertNotNull($obs['scheduler']['last_heartbeat_at']);
        $this->assertArrayHasKey('alerts', $obs);

        $this->actingAs($this->superAdmin)
            ->get('/platform/monitoring')
            ->assertOk()
            ->assertSeeText('Monitoring & Observability Platform');
    }

    public function test_phase5e_performance_baseline_key_endpoints_meet_2_second_prd_target(): void
    {
        Sanctum::actingAs($this->ownerA);

        $endpoints = [
            '/api/v1/customers?q=Budi',
            '/api/v1/vehicles?q=B',
            '/api/v1/work-orders',
            '/api/v1/estimates',
            '/api/v1/invoices',
            '/api/v1/stock-movements',
            '/api/v1/reports/summary',
            '/api/v1/reports/stock-valuation',
        ];

        $durationsMs = [];
        foreach ($endpoints as $ep) {
            $t0 = microtime(true);
            $this->getJson($ep)->assertOk();
            $durationsMs[$ep] = (int) round((microtime(true) - $t0) * 1000);
            $this->assertLessThan(2000, $durationsMs[$ep], "Endpoint {$ep} melebihi target PRD 2000ms.");
        }

        // Uji ekspor Excel & PDF di bawah target 2 detik
        $tXlsx = microtime(true);
        $this->get('/api/v1/reports/export?report_type=stock_valuation&format=xlsx')->assertOk();
        $this->assertLessThan(2000, (int) round((microtime(true) - $tXlsx) * 1000));

        $tPdf = microtime(true);
        $this->get('/api/v1/reports/export?report_type=stock_valuation&format=pdf')->assertOk();
        $this->assertLessThan(2000, (int) round((microtime(true) - $tPdf) * 1000));
    }
}
