<?php

namespace Tests\Feature\Phase7;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\PurchaseOrder;
use App\Models\Sparepart;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\Ai\AiAssistantService;
use App\Services\Platform\FeatureFlagService;
use App\Services\Purchasing\SupplierIntegrationService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase7AiAssistantAndSupplierIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakarta;

    private User $superAdmin;

    private User $ownerA;

    private User $ownerB;

    private User $saJakartaA;

    private User $mechanicJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();
        $this->superAdmin = User::query()->whereNull('tenant_id')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->mechanicJakartaA = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $this->branchJakarta = app(TenantContext::class)->withoutScope(
            fn () => Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail()
        );
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_v2_14_ai_assistant_enforces_feature_flag_pii_minimization_advisory_only_and_mechanic_feedback(): void
    {
        $cust = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $veh = Vehicle::withoutGlobalScopes()->where('customer_id', $cust->id)->firstOrFail();

        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakarta->id,
            'customer_id' => $cust->id,
            'vehicle_id' => $veh->id,
            'odometer' => 52000,
            'complaint' => 'Rem depan berdecit saat mengerem, hubungi 081234567890 atau budi@emailpribadi.com',
        ])->assertCreated()->json('data.id');
        $woSnapshotBefore = WorkOrder::withoutGlobalScopes()->findOrFail($woId)->only(['status', 'complaint', 'has_approved_estimate']);

        // 1. Sebelum feature flag aktif -> 403
        $this->postJson("/api/v1/v2/work-orders/{$woId}/ai-advisory")->assertForbidden();

        app(FeatureFlagService::class)->setFlag($this->superAdmin, AiAssistantService::FEATURE_FLAG, true, $this->tenantA->id);

        // 2. Hasilkan saran AI -> wajib berlabel SARAN, PII tersensor, tidak mengubah WO!
        $resp = $this->postJson("/api/v1/v2/work-orders/{$woId}/ai-advisory")
            ->assertCreated()
            ->json('data');

        $this->assertFalse($resp['auto_mutation_allowed']);
        $this->assertStringContainsString('SARAN AI', $resp['advisory_label']);

        $sugg = $resp['suggestion'];
        $contextJson = json_encode($sugg['sanitized_context_snapshot']);
        $this->assertStringNotContainsString('081234567890', $contextJson);
        $this->assertStringNotContainsString('budi@emailpribadi.com', $contextJson);
        $this->assertStringNotContainsString($cust->name, $contextJson);
        $this->assertTrue((bool) $sugg['incomplete_history_warning']);

        // Pastikan Work Order TIDAK dimutasi sedikit pun oleh AI!
        $this->assertSame($woSnapshotBefore, WorkOrder::withoutGlobalScopes()->findOrFail($woId)->only(['status', 'complaint', 'has_approved_estimate']));

        // 3. Mekanik mencatat feedback 'corrected' (tanpa catatan wajib 422, dengan catatan 200)
        Sanctum::actingAs($this->mechanicJakartaA);
        $this->postJson("/api/v1/v2/ai-advisories/{$sugg['id']}/feedback", [
            'feedback_status' => 'corrected',
            'feedback_notes' => '',
        ])->assertStatus(422);

        $this->postJson("/api/v1/v2/ai-advisories/{$sugg['id']}/feedback", [
            'feedback_status' => 'corrected',
            'feedback_notes' => 'Setelah dicek fisik, kampas rem masih tebal; sumber bunyi adalah debu pada kaliper.',
        ])->assertOk()->assertJsonPath('data.feedback_status', 'corrected');

        // 4. Tenant B tidak dapat mengakses saran AI milik Tenant A (404 / 403)!
        Sanctum::actingAs($this->ownerB);
        $this->postJson("/api/v1/v2/ai-advisories/{$sugg['id']}/feedback", [
            'feedback_status' => 'accepted',
        ])->assertStatus(404);
    }

    public function test_v2_16_supplier_adapter_enforces_po_approval_idempotency_no_auto_stock_in_timeout_safety_and_reconciliation(): void
    {
        Sanctum::actingAs($this->ownerA);

        $supId = $this->postJson('/api/v1/suppliers', [
            'code' => 'SUP-V216',
            'name' => 'PT Distributor Suku Cadang Nusantara',
            'phone' => '0215551234',
        ])->assertCreated()->json('data.id');
        $part = Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail();

        $poId = $this->postJson('/api/v1/purchase-orders', [
            'branch_id' => $this->branchJakarta->id,
            'supplier_id' => $supId,
            'status' => 'draft',
            'items' => [
                ['sparepart_id' => $part->id, 'qty_ordered' => 10, 'unit_cost' => 305000],
            ],
        ])->assertCreated()->json('data.id');

        // 1. Feature flag belum aktif -> 403
        $this->postJson("/api/v1/v2/purchase-orders/{$poId}/supplier-sync")->assertForbidden();

        app(FeatureFlagService::class)->setFlag($this->superAdmin, SupplierIntegrationService::FEATURE_FLAG, true, $this->tenantA->id);

        // Mapping SKU pemasok
        $this->postJson("/api/v1/v2/suppliers/{$supId}/sku-mappings", [
            'sparepart_id' => $part->id,
            'supplier_sku' => 'DIST-OLI-5W30-GALON',
            'supplier_unit' => 'galon',
            'conversion_factor' => 1,
            'supplier_unit_price' => 305000,
        ])->assertCreated();

        // 2. PO masih berstatus 'draft' (belum disetujui) -> WAJIB ditolak (422)!
        $this->postJson("/api/v1/v2/purchase-orders/{$poId}/supplier-sync")->assertStatus(422);

        // Setujui PO: draft -> submitted -> approved -> ordered
        $this->postJson("/api/v1/purchase-orders/{$poId}/transition", ['status' => 'submitted'])->assertOk();
        $this->postJson("/api/v1/purchase-orders/{$poId}/transition", ['status' => 'approved'])->assertOk();
        $this->postJson("/api/v1/purchase-orders/{$poId}/transition", ['status' => 'ordered'])->assertOk();

        $qtyBeforeSync = (float) BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchJakarta->id)
            ->where('sparepart_id', $part->id)
            ->value('qty_on_hand');

        // 3. Simulasi timeout -> sync gagal, PO lokal TETAP ADA, lalu retry idempoten berhasil!
        $failedSync = $this->postJson("/api/v1/v2/purchase-orders/{$poId}/supplier-sync", [
            'idempotency_key' => 'IDEM-SUP-PO-V216',
            'simulate_timeout' => true,
        ])->assertOk()->json('data');

        $this->assertSame('failed', $failedSync['sync_status']);
        $this->assertNotNull(PurchaseOrder::withoutGlobalScopes()->find($poId));

        $okSync = $this->postJson("/api/v1/v2/purchase-orders/{$poId}/supplier-sync", [
            'idempotency_key' => 'IDEM-SUP-PO-V216',
        ])->assertOk()->json('data');

        $this->assertSame('synced', $okSync['sync_status']);
        $this->assertNotNull($okSync['external_order_id']);

        // Kirim ulang dengan idempotency_key sama -> mengembalikan external_order_id yang sama (nol pesanan ganda!)
        $dupSync = $this->postJson("/api/v1/v2/purchase-orders/{$poId}/supplier-sync", [
            'idempotency_key' => 'IDEM-SUP-PO-V216',
        ])->assertOk()->json('data');
        $this->assertSame($okSync['external_order_id'], $dupSync['external_order_id']);

        // ATURAN WAJIB: Pengiriman PO ke pemasok TIDAK menambah stok gudang!
        $qtyAfterSync = (float) BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchJakarta->id)
            ->where('sparepart_id', $part->id)
            ->value('qty_on_hand');
        $this->assertEquals($qtyBeforeSync, $qtyAfterSync);

        // 4. Rekonsiliasi status: pemasok melaporkan 'cancelled' sementara PO lokal 'ordered' -> terdeteksi 'mismatch'!
        $rec = $this->postJson("/api/v1/v2/supplier-order-syncs/{$okSync['id']}/reconcile", [
            'simulated_supplier_status' => 'cancelled',
        ])->assertOk()->json('data');
        $this->assertSame('mismatch', $rec['reconciliation_status']);
    }
}
