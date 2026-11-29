<?php

namespace Tests\Feature\Phase2C;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Sparepart;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockOpnameAndInterBranchTransferTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Branch $branchJakartaA;

    private Branch $branchBandungA;

    private User $warehouseJakartaA;

    private User $managerMultiBranchA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->warehouseJakartaA = User::query()->where('email', 'warehouse@majujaya.demo.test')->firstOrFail();
        $this->managerMultiBranchA = User::query()->where('email', 'manager@majujaya.demo.test')->firstOrFail(); // Akses JKT & BDG

        [$this->branchJakartaA, $this->branchBandungA] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail(),
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_stock_opname_requires_manager_approval_and_inter_branch_transfer_locks_in_transit_until_receiver_confirms(): void
    {
        $partOli = app(TenantContext::class)->withoutScope(
            fn () => Sparepart::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sku', 'OLI-5W30-4L')->firstOrFail()
        );

        // 1. STOCK OPNAME: Petugas Gudang menghitung fisik 19 galon (sistem 20 -> selisih -1)
        Sanctum::actingAs($this->warehouseJakartaA);
        $opnameId = $this->postJson('/api/v1/stock-opnames', [
            'branch_id' => $this->branchJakartaA->id,
            'notes' => 'Perhitungan fisik akhir bulan',
            'items' => [
                ['sparepart_id' => $partOli->id, 'physical_qty' => 19, 'notes' => '1 galon bocor segel'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.items.0.variance_qty', -1)
            ->json('data.id');

        // Sebelum Manager menyetujui, stok sistem WAJIB masih 20!
        $invJakarta = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchJakartaA->id)
            ->where('sparepart_id', $partOli->id)
            ->firstOrFail();
        $this->assertEquals(20, (float) $invJakarta->qty_on_hand);

        // Petugas Gudang DILARANG menyetujui sendiri dokumen Stock Opname (403)!
        $this->postJson("/api/v1/stock-opnames/{$opnameId}/decide", [
            'decision' => 'approved',
        ])->assertForbidden();

        // Manager menyetujui Stock Opname -> barulah stok fisik Jakarta berubah menjadi 19!
        Sanctum::actingAs($this->managerMultiBranchA);
        $this->postJson("/api/v1/stock-opnames/{$opnameId}/decide", [
            'decision' => 'approved',
            'notes' => 'Selisih diverifikasi berita acara gudang',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertEquals(19, (float) $invJakarta->fresh()->qty_on_hand);

        // 2. ATURAN WAJIB #12: TRANSFER STOK ANTAR CABANG (Jakarta -> Bandung sebanyak 6 galon)
        Sanctum::actingAs($this->warehouseJakartaA);
        $transferId = $this->postJson('/api/v1/stock-transfers', [
            'from_branch_id' => $this->branchJakartaA->id,
            'to_branch_id' => $this->branchBandungA->id,
            'notes' => 'Distribusi stok ke cabang Bandung',
            'items' => [
                ['sparepart_id' => $partOli->id, 'qty' => 6],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'in_transit')
            ->json('data.id');

        // Stok Jakarta langsung berkurang ke 13, sedangkan stok Bandung MASIH 0 selama berstatus in_transit!
        $this->assertEquals(13, (float) $invJakarta->fresh()->qty_on_hand);
        $invBandungBefore = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchBandungA->id)
            ->where('sparepart_id', $partOli->id)
            ->first();
        $this->assertEquals(0, (float) ($invBandungBefore?->qty_on_hand ?? 0));

        // Petugas Gudang Jakarta (tidak punya akses Bandung) DILARANG mengonfirmasi penerimaan cabang Bandung (403)!
        $this->postJson("/api/v1/stock-transfers/{$transferId}/receive")->assertForbidden();

        // Barang dalam perjalanan TIDAK BISA DIPAKAI di cabang Bandung sebelum dikonfirmasi (422)!
        Sanctum::actingAs($this->managerMultiBranchA);
        $this->postJson('/api/v1/inventory/stock-out', [
            'branch_id' => $this->branchBandungA->id,
            'sparepart_id' => $partOli->id,
            'qty' => 1,
            'notes' => 'Coba pakai barang yang masih di jalan',
        ])->assertStatus(422);

        // Manager/Petugas cabang penerima mengonfirmasi kedatangan fisik di Bandung -> stok Bandung resmi menjadi 6!
        $this->postJson("/api/v1/stock-transfers/{$transferId}/receive", [
            'receive_notes' => '6 galon diterima utuh di gudang Bandung',
        ])->assertOk()->assertJsonPath('data.status', 'received');

        $invBandungAfter = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $this->branchBandungA->id)
            ->where('sparepart_id', $partOli->id)
            ->firstOrFail();
        $this->assertEquals(6, (float) $invBandungAfter->qty_on_hand);
        $this->assertEquals(310000, (float) $invBandungAfter->average_cost);

        // Verifikasi halaman Web /inventory merender tema iOS Liquid Glass dengan bersih
        $this->actingAs($this->managerMultiBranchA)->get('/inventory')
            ->assertOk()
            ->assertSee('ios-segmented-bar', false)
            ->assertSeeText('Pusat Inventori, Suku Cadang & Mutasi Cabang');
    }
}
