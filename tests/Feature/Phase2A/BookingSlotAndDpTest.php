<?php

namespace Tests\Feature\Phase2A;

use App\Enums\BookingPaymentStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleService;
use App\Models\VehicleType;
use App\Services\Booking\BookingService;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingSlotAndDpTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private User $ownerA;

    private User $cashierA;

    private User $customerUserA;

    private Branch $branchA1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->cashierA = User::query()->where('email', 'cashier@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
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

    public function test_slot_capacity_prevents_double_booking_and_releases_on_cancel_or_reschedule(): void
    {
        $this->branchA1->update(['slot_capacity_per_hour' => 2]);

        [$customer, $vehicle, $mobilType] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            VehicleType::query()->where('code', 'mobil')->firstOrFail(),
        ]);

        Sanctum::actingAs($this->ownerA);

        // Booking 1 di jam 09:00 berhasil
        $b1 = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'booking_date' => '2026-12-10',
            'booking_time' => '09:00',
            'complaint' => 'Servis berkala 1',
        ])->assertCreated();

        // Booking 2 (Walk-in tanpa kendaraan terdaftar sebelumnya!) di jam 09:00 berhasil
        $b2 = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'is_walk_in' => true,
            'walkin_customer_name' => 'Tamu Walkin Baru',
            'walkin_customer_phone' => '081988887777',
            'walkin_vehicle_type_id' => $mobilType->id,
            'walkin_plate_number' => 'B 7711 WLK',
            'walkin_brand' => 'Daihatsu',
            'walkin_model' => 'Terios',
            'booking_date' => '2026-12-10',
            'booking_time' => '09:00',
            'complaint' => 'Bunyi kaki-kaki depan',
        ])->assertCreated();

        $this->assertTrue($b2->json('data.is_walk_in'));

        // Booking 3 di jam 09:00 yang sama HARUS DITOLAK karena kapasitas slot = 2 sudah penuh!
        $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'booking_date' => '2026-12-10',
            'booking_time' => '09:00',
            'complaint' => 'Melebihi kapasitas slot',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['booking_time']);

        // Reschedule Booking 1 ke jam 10:00 membebaskan 1 kuota di jam 09:00
        $booking1Id = $b1->json('data.id');
        $this->patchJson("/api/v1/bookings/{$booking1Id}/reschedule", [
            'booking_date' => '2026-12-10',
            'booking_time' => '10:00',
        ])->assertOk();

        // Kini jam 09:00 kembali memiliki 1 slot kosong sehingga booking baru berhasil!
        $b3 = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'booking_date' => '2026-12-10',
            'booking_time' => '09:00',
            'complaint' => 'Masuk setelah slot terbuka kembali',
        ])->assertCreated();

        // Pembatalan booking juga melepaskan slot dengan mencatat alasan
        $booking3Id = $b3->json('data.id');
        $this->postJson("/api/v1/bookings/{$booking3Id}/cancel", [
            'reason' => 'Pelanggan ada keperluan mendadak',
        ])->assertOk()
            ->assertJsonPath('data.status', BookingStatus::Cancelled->value);
    }

    public function test_mandatory_dp_workflow_manual_transfer_verification_idempotency_expiry_protection_and_refund(): void
    {
        Storage::fake('local');

        // 1. Owner mengaktifkan kebijakan DP Wajib Rp 150.000
        Sanctum::actingAs($this->ownerA);
        $this->putJson('/api/v1/dp-settings', [
            'dp_mode' => 'mandatory',
            'calculation_type' => 'fixed',
            'fixed_amount' => 150000,
            'percentage_value' => 20,
            'payment_deadline_minutes' => 60,
            'refundable_before_hours' => 24,
        ])->assertOk();

        $customerVehicle = app(TenantContext::class)->withoutScope(
            fn () => Vehicle::withoutTenantScope()
                ->where('customer_id', $this->customerUserA->customer_id)
                ->firstOrFail()
        );

        $catalogService = app(TenantContext::class)->withoutScope(
            fn () => VehicleService::withoutTenantScope()
                ->where('tenant_id', $this->tenantA->id)
                ->firstOrFail()
        );

        // 2. Pelanggan membuat booking online -> Status WAJIB 'waiting_dp' (Menunggu DP), belum terkonfirmasi!
        Sanctum::actingAs($this->customerUserA);
        $bookingRes = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'vehicle_id' => $customerVehicle->id,
            'booking_date' => '2026-12-12',
            'booking_time' => '11:00',
            'service_ids' => [$catalogService->id],
            'complaint' => 'Servis rutin 20.000 km',
        ])->assertCreated();

        $bookingId = $bookingRes->json('data.id');
        $this->assertSame(BookingStatus::WaitingDp->value, $bookingRes->json('data.status'));
        $this->assertEquals(150000, $bookingRes->json('data.dp_required_amount'));

        // 3. Percobaan konfirmasi paksa oleh staf sebelum DP dibayar HARUS DITOLAK!
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/bookings/{$bookingId}/confirm")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['dp_status']);

        // 4. Pelanggan mengunggah bukti transfer manual -> Status menjadi 'waiting_verification' (BUKAN otomatis success!)
        Sanctum::actingAs($this->customerUserA);
        $uploadRes = $this->withHeader('Idempotency-Key', 'IDEMP-TRF-001')
            ->post("/api/v1/bookings/{$bookingId}/payments", [
                'payment_method' => 'manual_transfer',
                'amount' => 150000,
                'sender_bank_name' => 'Mandiri',
                'sender_account_name' => 'Andi Pratama',
                'proof_file' => UploadedFile::fake()->create('bukti-trf.jpg', 120, 'image/jpeg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $paymentId = $uploadRes->json('data.id');
        $this->assertSame(BookingPaymentStatus::WaitingVerification->value, $uploadRes->json('data.status'));

        // Idempotency: pengiriman ulang dengan Idempotency-Key yang sama tidak membuat pembayaran ganda
        $duplicateRes = $this->withHeader('Idempotency-Key', 'IDEMP-TRF-001')
            ->post("/api/v1/bookings/{$bookingId}/payments", [
                'payment_method' => 'manual_transfer',
                'amount' => 150000,
                'proof_file' => UploadedFile::fake()->create('bukti-trf-2.jpg', 120, 'image/jpeg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertSame($paymentId, $duplicateRes->json('data.id'));

        // 5. ATURAN WAJIB #10: Walaupun batas waktu DP telah lewat, slot yang menunggu verifikasi manual TIDAK BOLEH dilepas otomatis!
        Booking::withoutGlobalScopes()->whereKey($bookingId)->update([
            'dp_hold_expires_at' => now()->subMinutes(10),
        ]);
        $expiredCount = app(BookingService::class)->expireOverdueDpBookings($this->tenantA->id);
        $this->assertSame(0, $expiredCount);
        $this->assertSame(BookingStatus::WaitingDp->value, Booking::withoutGlobalScopes()->find($bookingId)->status);

        // Bandingkan dengan booking lain tanpa bukti transfer yang lewat batas waktu -> harus expired otomatis!
        Sanctum::actingAs($this->customerUserA);
        $unpaidBookingRes = $this->postJson('/api/v1/bookings', [
            'branch_id' => $this->branchA1->id,
            'vehicle_id' => $customerVehicle->id,
            'booking_date' => '2026-12-12',
            'booking_time' => '13:00',
            'complaint' => 'Booking tanpa bayar DP',
        ])->assertCreated();
        $unpaidBookingId = $unpaidBookingRes->json('data.id');
        Booking::withoutGlobalScopes()->whereKey($unpaidBookingId)->update([
            'dp_hold_expires_at' => now()->subMinutes(5),
        ]);
        $this->assertSame(1, app(BookingService::class)->expireOverdueDpBookings($this->tenantA->id));
        $this->assertSame(BookingStatus::Expired->value, Booking::withoutGlobalScopes()->find($unpaidBookingId)->status);

        // 6. Kasir memeriksa & menyetujui bukti transfer -> Pembayaran 'success' & Booking otomatis 'confirmed'!
        Sanctum::actingAs($this->cashierA);
        $this->postJson("/api/v1/booking-payments/{$paymentId}/verify", [
            'decision' => 'approve',
            'notes' => 'Mutasi rekening BCA cocok Rp 150.000',
        ])->assertOk()
            ->assertJsonPath('data.status', BookingPaymentStatus::Success->value)
            ->assertJsonPath('data.verified_by', $this->cashierA->id);

        $confirmedBooking = Booking::withoutGlobalScopes()->findOrFail($bookingId);
        $this->assertSame(BookingStatus::Confirmed->value, $confirmedBooking->status);
        $this->assertSame('paid', $confirmedBooking->dp_status);

        // 7. Refund sebagian DP tercatat dengan benar
        $this->postJson("/api/v1/booking-payments/{$paymentId}/refund", [
            'amount' => 50000,
            'refund_method' => 'manual_transfer',
            'reason' => 'Pengembalian kelebihan uang muka',
        ])->assertCreated();

        $this->assertDatabaseHas('booking_payments', [
            'id' => $paymentId,
            'status' => BookingPaymentStatus::PartiallyRefunded->value,
        ]);
    }
}
