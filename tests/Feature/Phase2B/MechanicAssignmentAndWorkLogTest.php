<?php

namespace Tests\Feature\Phase2B;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\MechanicWorkLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MechanicAssignmentAndWorkLogTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakartaA;

    private User $saJakartaA;

    private User $mechanicA;

    private User $customerUserA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->mechanicA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();

        $this->branchJakartaA = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('branch_code', 'JKT-SLT')
                ->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_mechanic_assigned_only_scope_execution_gates_additional_finding_revision_and_offline_sync_idempotency(): void
    {
        Storage::fake('local');

        [$customer, $vehicle1, $vehicle2] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0001')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 4567 XYZ')->firstOrFail(),
        ]);

        Sanctum::actingAs($this->saJakartaA);

        // Buat 2 Work Order berbeda: WO #1 ditugaskan ke Hendra (mechanicA), WO #2 TIDAK ditugaskan ke Hendra
        $woAssignedId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle1->id,
            'complaint' => 'Ganti oli & cek rem depan',
        ])->assertCreated()->json('data.id');

        $woUnassignedId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle2->id,
            'complaint' => 'Servis CVT Vario',
        ])->assertCreated()->json('data.id');

        $v1Id = $this->postJson("/api/v1/work-orders/{$woAssignedId}/estimates", [
            'items' => [
                ['item_type' => 'service', 'item_name' => 'Servis Rem & Ganti Oli', 'qty' => 1, 'unit_price' => 250000, 'tax_rate' => 11],
            ],
        ])->assertCreated()->json('data.versions.0.id');

        // Tugaskan mechanicA ke WO #1
        $assignmentId = $this->postJson("/api/v1/work-orders/{$woAssignedId}/mechanic-assignments", [
            'mechanic_id' => $this->mechanicA->id,
            'assignment_role' => 'lead',
            'estimated_minutes' => 45,
        ])->assertCreated()->json('data.id');

        // 1. PEMBATASAN SCOPE MEKANIK: Mekanik HANYA melihat WO #1, dan DITOLAK (403) melihat/mencatat log pada WO #2!
        Sanctum::actingAs($this->mechanicA);
        $visibleWos = $this->getJson('/api/v1/work-orders')->assertOk()->json('data');
        $this->assertCount(1, $visibleWos);
        $this->assertSame($woAssignedId, $visibleWos[0]['id']);

        $this->getJson("/api/v1/work-orders/{$woUnassignedId}")->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$woUnassignedId}/mechanic-logs", [
            'log_type' => 'progress_note',
            'notes' => 'Coba akses WO mekanik lain',
        ])->assertForbidden();

        // 2. GATE ATURAN WAJIB #1: Mekanik DILARANG klik Mulai Kerja sebelum estimasi disetujui & WO berstatus Dikerjakan!
        $this->postJson("/api/v1/work-orders/{$woAssignedId}/mechanic-logs", [
            'mechanic_assignment_id' => $assignmentId,
            'log_type' => 'start',
        ])->assertStatus(422)->assertJsonValidationErrors(['work_order']);

        // 3. Pelanggan menyetujui Estimasi V1 -> SA mengubah status WO ke Dikerjakan -> Mekanik berhasil Mulai Kerja!
        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", [
            'decision' => 'approved',
        ])->assertOk();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woAssignedId}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertOk();

        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/work-orders/{$woAssignedId}/mechanic-logs", [
            'mechanic_assignment_id' => $assignmentId,
            'log_type' => 'start',
            'notes' => 'Mulai pembongkaran kaliper rem',
        ])->assertCreated()->assertJsonPath('data.assignment_status', 'in_progress');

        // 4. Mekanik menemukan kerusakan tambahan + unggah foto bukti -> SA konversi menjadi Estimasi V2 -> WO terkunci lagi!
        $findingLogId = $this->post("/api/v1/work-orders/{$woAssignedId}/mechanic-logs", [
            'mechanic_assignment_id' => $assignmentId,
            'log_type' => 'additional_finding',
            'notes' => 'Kampas rem depan tipis di bawah batas aman 2mm',
            'requested_items_payload' => [
                ['item_type' => 'sparepart', 'item_name' => 'Kampas Rem Depan Zenix', 'qty' => 1, 'unit_price' => 450000],
            ],
            'photo' => UploadedFile::fake()->create('kampas-aus.jpg', 120, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->saJakartaA);
        $convRes = $this->postJson("/api/v1/mechanic-logs/{$findingLogId}/convert-to-estimate")->assertCreated();
        $v2Data = collect($convRes->json('data.versions'))->firstWhere('version_code', 'V2');

        // Selama V2 belum disetujui, WO berada di waiting_approval sehingga mekanik DILARANG menyelesaikan kerja!
        Sanctum::actingAs($this->mechanicA);
        $this->postJson("/api/v1/work-orders/{$woAssignedId}/mechanic-logs", [
            'mechanic_assignment_id' => $assignmentId,
            'log_type' => 'complete',
        ])->assertStatus(422);

        // 5. Pelanggan menyetujui V2 -> SA mengembalikan WO ke Dikerjakan -> Mekanik melakukan sinkronisasi offline draft & Selesai!
        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v2Data['id']}/decide", [
            'decision' => 'approved',
        ])->assertOk();

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woAssignedId}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertOk();

        // Uji Idempotensi sync-batch (pengiriman berulang draft offline tidak menduplikasi baris mechanic_work_logs!)
        Sanctum::actingAs($this->mechanicA);
        $batchPayload = [
            'drafts' => [
                [
                    'work_order_id' => $woAssignedId,
                    'mechanic_assignment_id' => $assignmentId,
                    'client_draft_uuid' => 'OFFLINE-DRAFT-UUID-0001',
                    'log_type' => 'checklist',
                    'notes' => 'Torsi baut roda 103 Nm terverifikasi',
                    'checklist_payload' => ['torsi_roda' => 'ok', 'minyak_rem' => 'ok'],
                ],
                [
                    'work_order_id' => $woAssignedId,
                    'mechanic_assignment_id' => $assignmentId,
                    'client_draft_uuid' => 'OFFLINE-DRAFT-UUID-0002',
                    'log_type' => 'complete',
                    'duration_minutes' => 50,
                    'notes' => 'Seluruh item V1 & V2 selesai dipasang',
                ],
            ],
        ];

        $this->postJson('/api/v1/mechanic-tasks/sync-batch', $batchPayload)->assertOk()->assertJsonPath('data.synced_count', 2);
        // Kirim ulang batch yang sama persis (simulasi koneksi putus-nyambung di bengkel)
        $this->postJson('/api/v1/mechanic-tasks/sync-batch', $batchPayload)->assertOk()->assertJsonPath('data.synced_count', 2);

        $this->assertSame(
            1,
            MechanicWorkLog::withoutGlobalScopes()->where('client_draft_uuid', 'OFFLINE-DRAFT-UUID-0001')->count()
        );

        // Verifikasi Web UI Papan Tugas Mekanik & penyembunyian nominal harga estimasi untuk role Mekanik
        $this->actingAs($this->mechanicA)->get('/mechanic-tasks')->assertOk()->assertSeeText('Papan Tugas & Aktivitas Mekanik');
        $this->actingAs($this->mechanicA)->get("/work-orders/{$woAssignedId}?tab=estimasi")
            ->assertOk()
            ->assertSeeText('Akses informasi harga dibatasi');

        $woFinal = WorkOrder::withoutGlobalScopes()->with('items')->findOrFail($woAssignedId);
        $this->assertTrue($woFinal->items->every(fn ($it) => $it->work_status === 'completed'));
    }
}
