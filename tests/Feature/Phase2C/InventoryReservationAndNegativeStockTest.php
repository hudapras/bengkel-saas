<?php

namespace Tests\Feature\Phase2C;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class InventoryReservationAndNegativeStockTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakartaA;

    private User $saJakartaA;

    private User $warehouseJakartaA;

    private User $customerUserA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();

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

    public function test_auto_reservation_on_estimate_approval_consumption_return_cancel_release_and_negative_stock_prevention(): void
    {
        [$customer, $vehicle1, $vehicle2, $partOli] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0001')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 4567 XYZ')->firstOrFail(),
            Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail(), // Stok awal JKT: 20
        ]);

        // 1. Petugas Gudang menambah master suku cadang baru & uji penolakan stok keluar melebihi saldo (Anti-Stok Negatif!)
        Sanctum::actingAs($this->warehouseJakartaA);
        $filterPartId = $this->postJson('/api/v1/spareparts', [
            'sku' => 'FLT-OLI-ZNX',
            'name' => 'Filter Oli Innova Zenix',
            'unit' => 'pcs',
            'cost_price' => 65000,
            'selling_price' => 95000,
            'default_min_stock' => 5,
            'initial_qty' => 10,
            'branch_id' => $this->branchJakartaA->id,
        ])->assertCreated()->json('data.id');

        // Stok keluar 15 dari saldo 10 WAJIB DITOLAK (422)!
        $this->postJson('/api/v1/inventory/stock-out', [
            'branch_id' => $this->branchJakartaA->id,
            'sparepart_id' => $filterPartId,
            'qty' => 15,
            'notes' => 'Coba kurangi melebihi stok',
        ])->assertStatus(422)->assertJsonValidationErrors(['qty']);

        // 2. SA membuat WO #1 dengan 3 galon OLI-5W30-4L -> menyusun Estimasi V1
        Sanctum::actingAs($this->saJakartaA);
        $wo1Id = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle1->id,
            'complaint' => 'Ganti oli mesin berkala',
        ])->assertCreated()->json('data.id');

        $v1Id = $this->postJson("/api/v1/work-orders/{$wo1Id}/estimates", [
            'items' => [
                ['item_type' => 'sparepart', 'sparepart_id' => $partOli->id, 'qty' => 3, 'tax_rate' => 11],
            ],
        ])->assertCreated()->json('data.versions.0.id');

        // Sebelum disetujui, stok belum dikunci (qty_on_hand = 20, qty_reserved = 0)
        $invBefore = BranchInventory::withoutGlobalScopes()->where('branch_id', $this->branchJakartaA->id)->where('sparepart_id', $partOli->id)->firstOrFail();
        $this->assertEquals(20, (float) $invBefore->qty_on_hand);
        $this->assertEquals(0, (float) $invBefore->qty_reserved);

        // 3. ATURAN WAJIB #3: Pelanggan menyetujui V1 -> 3 galon OTOMATIS DIRESERVASI (qty_on_hand tetap 20, qty_reserved = 3, available = 17)!
        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", [
            'decision' => 'approved',
        ])->assertOk();

        $invReserved = $invBefore->fresh();
        $this->assertEquals(20, (float) $invReserved->qty_on_hand);
        $this->assertEquals(3, (float) $invReserved->qty_reserved);
        $this->assertEquals(17, $invReserved->availableQty());

        // 4. ATURAN WAJIB #4: Gudang mengeluarkan 3 galon untuk WO #1 -> BARU pada tahap ini qty_on_hand berkurang ke 17 & qty_reserved kembali 0!
        Sanctum::actingAs($this->warehouseJakartaA);
        $resList = $this->getJson("/api/v1/work-orders/{$wo1Id}/stock-reservations")->assertOk()->json('data');
        $resId = $resList[0]['id'];

        // Uji gagal konsumsi melebihi stok (coba pakai 50 galon -> 422!)
        $this->postJson("/api/v1/work-orders/{$wo1Id}/stock-consumptions", [
            'stock_reservation_id' => $resId,
            'qty' => 50,
        ])->assertStatus(422)->assertJsonValidationErrors(['qty']);

        $this->postJson("/api/v1/work-orders/{$wo1Id}/stock-consumptions", [
            'stock_reservation_id' => $resId,
            'qty' => 3,
        ])->assertCreated();

        $invAfterConsume = $invBefore->fresh();
        $this->assertEquals(17, (float) $invAfterConsume->qty_on_hand);
        $this->assertEquals(0, (float) $invAfterConsume->qty_reserved);

        // Retur 1 galon tidak terpakai kembali ke gudang -> qty_on_hand naik menjadi 18!
        $this->postJson("/api/v1/stock-reservations/{$resId}/return", [
            'qty' => 1,
            'notes' => 'Sisa 1 galon utuh dikembalikan mekanik',
        ])->assertCreated();
        $this->assertEquals(18, (float) $invBefore->fresh()->qty_on_hand);

        // 5. ATURAN WAJIB #5: Buat WO #2, setujui estimasi (reservasi 5 galon -> on_hand 18, reserved 5), lalu BATALKAN WO #2 -> reservasi WAJIB LEPAS!
        Sanctum::actingAs($this->saJakartaA);
        $wo2Id = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle2->id,
            'complaint' => 'Rencana flushing oli',
        ])->assertCreated()->json('data.id');

        $wo2V1Id = $this->postJson("/api/v1/work-orders/{$wo2Id}/estimates", [
            'items' => [
                ['item_type' => 'sparepart', 'sparepart_id' => $partOli->id, 'qty' => 5, 'tax_rate' => 11],
            ],
        ])->assertCreated()->json('data.versions.0.id');

        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$wo2V1Id}/decide", ['decision' => 'approved'])->assertOk();
        $this->assertEquals(5, (float) $invBefore->fresh()->qty_reserved);

        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$wo2Id}/transition", [
            'status' => WorkOrderStatus::Cancelled->value,
            'notes' => 'Pelanggan membatalkan WO ke-2',
        ])->assertOk();

        $invAfterCancel = $invBefore->fresh();
        $this->assertEquals(18, (float) $invAfterCancel->qty_on_hand);
        $this->assertEquals(0, (float) $invAfterCancel->qty_reserved);

        // 6. IMMUTABILITY LEDGER: Baris StockMovement dilarang diubah atau dihapus!
        $anyMovement = StockMovement::withoutGlobalScopes()->firstOrFail();
        try {
            $anyMovement->update(['notes' => 'Manipulasi kartu stok']);
            $this->fail('StockMovement seharusnya melempar LogicException saat di-update.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // 7. ISOLASI LINTAS-TENANT: Owner Tenant B dilarang membaca suku cadang Tenant A
        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/v1/spareparts/{$filterPartId}")->assertNotFound();
    }
}
