<?php

namespace Tests\Feature\Phase2A;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperationalIsolationAndWebTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $ownerA;

    private User $ownerB;

    private User $saJakartaA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_cross_tenant_and_cross_branch_isolation_on_bookings_checkins_and_work_orders(): void
    {
        $ctx = app(TenantContext::class);

        [$branchBandungA, $customerA, $vehicleA, $branchSurabayaB, $customerB, $vehicleB] = $ctx->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'BDG-UTR')->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantB->id)->firstOrFail(),
        ]);

        // 1. Owner Tenant B membuat Booking & Work Order di Surabaya
        Sanctum::actingAs($this->ownerB);
        $bookingBId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $branchSurabayaB->id,
            'customer_id' => $customerB->id,
            'vehicle_id' => $vehicleB->id,
            'booking_date' => '2026-12-20',
            'booking_time' => '10:00',
            'complaint' => 'Servis Tenant B',
        ])->assertCreated()->json('data.id');

        $woBId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $branchSurabayaB->id,
            'customer_id' => $customerB->id,
            'vehicle_id' => $vehicleB->id,
            'complaint' => 'WO Rahasia Tenant B',
        ])->assertCreated()->json('data.id');

        // 2. Owner Tenant A membuat Booking & Work Order di Cabang Bandung (Cabang A2)
        Sanctum::actingAs($this->ownerA);
        $bookingBandungId = $this->postJson('/api/v1/bookings', [
            'branch_id' => $branchBandungA->id,
            'customer_id' => $customerA->id,
            'vehicle_id' => $vehicleA->id,
            'booking_date' => '2026-12-20',
            'booking_time' => '10:00',
            'complaint' => 'Servis Cabang Bandung',
        ])->assertCreated()->json('data.id');

        $woBandungId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $branchBandungA->id,
            'customer_id' => $customerA->id,
            'vehicle_id' => $vehicleA->id,
            'complaint' => 'WO Cabang Bandung',
        ])->assertCreated()->json('data.id');

        // 3. Isolasi Lintas-Tenant: Owner Tenant A DILARANG melihat atau memodifikasi Booking / WO milik Tenant B!
        $this->getJson("/api/v1/bookings/{$bookingBId}")->assertNotFound();
        $this->postJson("/api/v1/bookings/{$bookingBId}/cancel", ['reason' => 'Hack'])->assertNotFound();
        $this->getJson("/api/v1/work-orders/{$woBId}")->assertNotFound();
        $this->postJson("/api/v1/work-orders/{$woBId}/transition", ['status' => 'cancelled', 'notes' => 'Hack'])->assertNotFound();

        // 4. Isolasi Lintas-Cabang: SA Jakarta (Cabang A1) DILARANG mengakses Booking / WO milik Cabang Bandung (Cabang A2)!
        Sanctum::actingAs($this->saJakartaA);
        $this->getJson("/api/v1/bookings/{$bookingBandungId}")->assertNotFound();
        $this->getJson("/api/v1/work-orders/{$woBandungId}")->assertNotFound();
        $this->postJson('/api/v1/bookings', [
            'branch_id' => $branchBandungA->id,
            'customer_id' => $customerA->id,
            'vehicle_id' => $vehicleA->id,
            'booking_date' => '2026-12-21',
            'booking_time' => '09:00',
            'complaint' => 'Coba buat di cabang tidak ditugaskan',
        ])->assertForbidden();
    }

    public function test_phase2a_web_pages_and_12_tab_work_order_detail_render_cleanly(): void
    {
        [$branchA1, $customerA, $vehicleA] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
        ]);

        Sanctum::actingAs($this->ownerA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $branchA1->id,
            'customer_id' => $customerA->id,
            'vehicle_id' => $vehicleA->id,
            'complaint' => 'Pengecekan sistem pengereman',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->ownerA)->get('/dashboard')
            ->assertOk()
            ->assertSeeText('Booking Hari Ini')
            ->assertSeeText('Kendaraan Masuk');

        $this->actingAs($this->ownerA)->get('/bookings')->assertOk();
        $this->actingAs($this->ownerA)->get('/dp-payments')->assertOk();
        $this->actingAs($this->ownerA)->get('/checkins')->assertOk();
        $this->actingAs($this->ownerA)->get('/work-orders')->assertOk();

        // Verifikasi halaman Work Order Detail menampilkan seluruh 12 tab Service Advisor & tema iOS Liquid Glass
        $this->actingAs($this->ownerA)->get("/work-orders/{$woId}")
            ->assertOk()
            ->assertSee('ios-mesh-bg', false)
            ->assertSee('ios-segmented-bar', false)
            ->assertSee('bmsNumberInput', false)
            ->assertSeeText('Overview')
            ->assertSeeText('Customer & Vehicle')
            ->assertSeeText('Check-in')
            ->assertSeeText('Estimasi')
            ->assertSeeText('Approval')
            ->assertSeeText('Pekerjaan')
            ->assertSeeText('Mekanik')
            ->assertSeeText('Sparepart')
            ->assertSeeText('QC')
            ->assertSeeText('Invoice')
            ->assertSeeText('Payment')
            ->assertSeeText('Activity History');
    }

    public function test_indonesian_number_normalization_and_decimal_stripping_prevent_extra_zeros(): void
    {
        [$branchA1, $customerA, $vehicleA] = app(TenantContext::class)->withoutScope(fn () => [
            Branch::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('branch_code', 'JKT-SLT')->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
        ]);

        Sanctum::actingAs($this->ownerA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $branchA1->id,
            'customer_id' => $customerA->id,
            'vehicle_id' => $vehicleA->id,
            'complaint' => 'Uji input nominal format Indonesia',
        ])->assertCreated()->json('data.id');

        // 1. Kirim form Web dengan format ribuan titik & desimal koma khas Indonesia ("1,5" qty x "Rp 250.000" unit_price)
        $this->actingAs($this->ownerA)->post("/work-orders/{$woId}/items", [
            'item_type' => 'sparepart',
            'item_name' => 'Oli Transmisi ATF',
            'qty' => '1,5',
            'unit_price' => 'Rp 250.000',
        ])->assertRedirect();

        // Pastikan tersimpan presisi 1.50 dan 250000.00 (BUKAN 25000000 / kelebihan nol!)
        $this->assertDatabaseHas('work_order_items', [
            'work_order_id' => $woId,
            'item_name' => 'Oli Transmisi ATF',
            'qty' => 1.50,
            'unit_price' => 250000.00,
        ]);

        // 2. Pastikan nilai desimal database (mis. tax_percentage = 11.00 & fixed_amount = 100000.00) dirender tanpa ekor '.00' yang memicu kelebihan nol
        $this->actingAs($this->ownerA)->put('/dp-settings', [
            'dp_mode' => 'optional',
            'calculation_type' => 'fixed',
            'fixed_amount' => '150.000',
            'percentage_value' => '20,5',
            'payment_deadline_minutes' => '120',
            'refundable_before_hours' => '24',
        ])->assertRedirect();

        $this->assertDatabaseHas('tenant_dp_settings', [
            'tenant_id' => $this->tenantA->id,
            'fixed_amount' => 150000.00,
            'percentage_value' => 20.50,
        ]);

        $dpPage = $this->actingAs($this->ownerA)->get('/dp-payments')->assertOk();
        // Kanonikal initial harus '150000' (bukan '150000.00' yang berisiko terbaca 15.000.000)
        $dpPage->assertSee("initial: '150000'", false);
    }
}
