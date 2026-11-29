<?php

namespace Tests\Feature\Phase2A;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\TenantVehicleType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleService;
use App\Models\WorkOrder;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckinAndWorkOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private User $serviceAdvisorA;

    private Branch $branchA1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->serviceAdvisorA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->branchA1 = app(TenantContext::class)->withoutScope(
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

    public function test_booking_to_checkin_creates_single_work_order_preserves_checklist_and_price_snapshots_and_flags_lower_odometer(): void
    {
        Storage::fake('local');

        [$customer, $vehicle, $service] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(), // Odometer awal: 24500
            VehicleService::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('code', 'SRV-MBL-01')->firstOrFail(), // Harga: 350000
        ]);

        Sanctum::actingAs($this->serviceAdvisorA);

        // 1. Buat Booking Terkonfirmasi
        $bookingRes = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'booking_date' => '2026-12-15',
            'booking_time' => '09:00',
            'service_ids' => [$service->id],
            'complaint' => 'AC kurang dingin & ganti oli',
        ])->assertCreated();

        $bookingId = $bookingRes->json('data.id');

        // 2. Lakukan Check-in dengan upload foto & odometer lebih kecil (20000 < 24500) untuk menguji deteksi anomali odometer
        $checkinRes = $this->post('/api/v1/checkins', [
            'booking_id' => $bookingId,
            'odometer_value' => 20000,
            'fuel_level' => 'half',
            'customer_complaint' => 'AC kurang dingin & ganti oli mesin',
            'checklist_items' => [
                ['item_name' => 'Kondisi Body Depan', 'result_status' => 'attention', 'notes' => 'Baret tipis bumper kiri'],
                ['item_name' => 'Lampu Utama', 'result_status' => 'good', 'notes' => null],
            ],
            'photos' => [
                'front' => UploadedFile::fake()->create('depan.jpg', 100, 'image/jpeg'),
                'dashboard' => UploadedFile::fake()->create('odometer.jpg', 100, 'image/jpeg'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $checkinRes->assertJsonPath('data.odometer_reading.verification_status', 'needs_verification')
            ->assertJsonCount(2, 'data.photos')
            ->assertJsonCount(2, 'data.inspection.items');

        $woId = $checkinRes->json('data.work_order.id');
        $this->assertNotNull($woId);
        $this->assertTrue($vehicle->fresh()->odometer_needs_verification);

        // 3. ATURAN WAJIB #7: Percobaan mengonversi booking yang sama menjadi WO ke-2 HARUS DITOLAK!
        $this->postJson('/api/v1/checkins', [
            'booking_id' => $bookingId,
            'odometer_value' => 25000,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['booking_id']);

        $this->postJson('/api/v1/work-orders', [
            'booking_id' => $bookingId,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['booking_id']);

        // 4. SNAPSHOT INTEGRITY: Ubah checklist master jenis kendaraan & harga master jasa;
        // pastikan data historis Check-in dan harga item Work Order TIDAK BERUBAH!
        app(TenantContext::class)->withoutScope(function () use ($service, $vehicle): void {
            $service->update(['base_price' => 999000]);
            TenantVehicleType::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->where('vehicle_type_id', $vehicle->vehicle_type_id)
                ->update(['checklist_config' => ['Checklist Baru Masa Depan']]);
        });

        $woDetail = $this->getJson("/api/v1/work-orders/{$woId}")->assertOk();
        $this->assertEquals(350000, $woDetail->json('data.items.0.unit_price'));

        $checkinId = $checkinRes->json('data.id');
        $checkinDetail = $this->getJson("/api/v1/checkins/{$checkinId}")->assertOk();
        $this->assertSame('Kondisi Body Depan', $checkinDetail->json('data.inspection.items.0.item_name'));
    }

    public function test_work_order_state_machine_enforces_estimate_approval_gate_qc_gate_and_status_history(): void
    {
        [$customer, $vehicle] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
        ]);

        Sanctum::actingAs($this->serviceAdvisorA);

        $woRes = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchA1->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'odometer' => 25000,
            'complaint' => 'Rem berdecit saat kecepatan rendah',
        ])->assertCreated();

        $woId = $woRes->json('data.id');

        // Transisi ilegal lompat dari Check-in langsung ke Selesai harus ditolak!
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::Completed->value,
        ])->assertStatus(422);

        // Transisi sah: Check-in -> Menunggu Persetujuan
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::WaitingApproval->value,
            'notes' => 'Estimasi dikirim ke pelanggan',
        ])->assertOk()
            ->assertJsonPath('data.status', WorkOrderStatus::WaitingApproval->value);

        // ATURAN WAJIB #1: Menunggu Persetujuan -> Dikerjakan TANPA approval estimasi HARUS DITOLAK!
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Tandai estimasi telah disetujui -> barulah transisi ke Dikerjakan diizinkan!
        WorkOrder::withoutGlobalScopes()->whereKey($woId)->update(['has_approved_estimate' => true]);

        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
            'notes' => 'Estimasi disetujui, mekanik mulai bekerja',
        ])->assertOk()
            ->assertJsonPath('data.status', WorkOrderStatus::InProgress->value);

        // Masuk ke QC
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::Qc->value,
        ])->assertOk();

        // QC Gate: QC -> Siap Diambil TANPA qc_passed = true HARUS DITOLAK!
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::ReadyForPickup->value,
        ])->assertStatus(422);

        // Pembatalan WO wajib menyertakan alasan & riwayat status tidak boleh hilang
        $woCancelTarget = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchA1->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'complaint' => 'Cek aki',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/work-orders/{$woCancelTarget}/transition", [
            'status' => WorkOrderStatus::Cancelled->value,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['notes']);

        $cancelled = $this->postJson("/api/v1/work-orders/{$woCancelTarget}/transition", [
            'status' => WorkOrderStatus::Cancelled->value,
            'notes' => 'Pelanggan menunda servis ke minggu depan',
        ])->assertOk();

        $this->assertGreaterThanOrEqual(2, count($cancelled->json('data.status_histories')));
    }
}
