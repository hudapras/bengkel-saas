<?php

namespace Tests\Feature\Phase2B;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\EstimateApprovalToken;
use App\Models\FleetCompany;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EstimateVersioningAndOtpApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Branch $branchJakartaA;

    private Branch $branchBandungA;

    private User $ownerA;

    private User $saJakartaA;

    private User $customerUserA;

    private User $fleetManagerA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->tenantA = Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->firstOrFail();
        $this->tenantB = Tenant::query()->where('slug', 'bengkel-sentosa-motor-demo')->firstOrFail();

        $this->ownerA = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $this->saJakartaA = User::query()->where('email', 'sa@majujaya.demo.test')->firstOrFail();
        $this->customerUserA = User::query()->where('email', 'pelanggan@majujaya.demo.test')->firstOrFail();
        $this->fleetManagerA = User::query()->where('email', 'fleet@majujaya.demo.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();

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

    public function test_estimate_v1_v2_v3_immutability_otp_security_lockout_expiry_and_rejection_fallback(): void
    {
        [$customer, $vehicle] = app(TenantContext::class)->withoutScope(fn () => [
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0001')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 1234 ABC')->firstOrFail(),
        ]);

        Sanctum::actingAs($this->saJakartaA);

        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'odometer' => 26000,
            'complaint' => 'Servis berkala & cek kaki-kaki',
        ])->assertCreated()->json('data.id');

        // 1. Susun & kirim Estimasi V1 -> otomatis mengubah WO menjadi Menunggu Persetujuan
        $estRes = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'customer_notes' => 'Estimasi awal servis berkala',
            'items' => [
                ['item_type' => 'service', 'item_name' => 'Jasa Servis Berkala', 'qty' => 1, 'unit_price' => 300000, 'tax_rate' => 11],
                ['item_type' => 'sparepart', 'item_name' => 'Oli Mesin Sintetis 4L', 'qty' => 1, 'unit_price' => 400000, 'tax_rate' => 11],
            ],
        ])->assertCreated();

        $estimateId = $estRes->json('data.id');
        $v1Id = $estRes->json('data.versions.0.id');
        // (300.000 + 400.000) + PPN 11% (77.000) = 777.000
        $this->assertEquals(777000, $estRes->json('data.versions.0.grand_total'));
        $this->assertSame(WorkOrderStatus::WaitingApproval->value, WorkOrder::withoutGlobalScopes()->find($woId)->status);

        // 2. Terbitkan tautan OTP sementara -> pastikan token & OTP tidak disimpan plaintext di database!
        $otpRes = $this->postJson("/api/v1/estimate-versions/{$v1Id}/otp-link", [
            'expires_in_hours' => 12,
        ])->assertCreated();

        $plainToken = $otpRes->json('data.token');
        $plainOtp = $otpRes->json('data.otp_code');
        $tokenRow = EstimateApprovalToken::withoutGlobalScopes()->where('estimate_version_id', $v1Id)->firstOrFail();
        $this->assertNotSame($plainToken, $tokenRow->token_hash);
        $this->assertNotSame($plainOtp, $tokenRow->otp_hash);

        // 3. Pengujian halaman publik tanpa login (menggunakan sesi tamu terpisah)
        $this->app['auth']->forgetGuards();
        app(TenantContext::class)->clear();

        $this->get("/approval/{$plainToken}")->assertOk()->assertSeeText('Langkah 1: Verifikasi Kode Keamanan OTP');
        $this->getJson("/api/v1/public/estimate-approvals/{$plainToken}")
            ->assertOk()
            ->assertJsonPath('data.version_code', 'V1')
            ->assertJsonPath('data.otp_verified', false);

        // Percobaan menyetujui tanpa verifikasi OTP WAJIB ditolak (422)
        $this->postJson("/api/v1/public/estimate-approvals/{$plainToken}/decide", [
            'decision' => 'approved',
        ])->assertStatus(422)->assertJsonValidationErrors(['otp_code']);

        // 4. Uji Brute-Force Lockout: 5 kali OTP salah mengunci token meskipun percobaan ke-6 memakai OTP benar!
        $wrongOtp = $plainOtp === '000000' ? '999999' : '000000';
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson("/api/v1/public/estimate-approvals/{$plainToken}/verify-otp", [
                'otp_code' => $wrongOtp,
            ])->assertStatus(422);
        }
        $this->assertSame(5, $tokenRow->fresh()->attempt_count);

        $this->postJson("/api/v1/public/estimate-approvals/{$plainToken}/verify-otp", [
            'otp_code' => $plainOtp,
        ])->assertStatus(422);

        // 5. SA menerbitkan tautan OTP baru, uji tautan kedaluwarsa, lalu terbitkan tautan sah & setujui V1!
        Sanctum::actingAs($this->saJakartaA);
        $expiredLinkRes = $this->postJson("/api/v1/estimate-versions/{$v1Id}/otp-link")->assertCreated();
        $expiredPlainToken = $expiredLinkRes->json('data.token');
        EstimateApprovalToken::withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $expiredPlainToken))
            ->update(['expires_at' => now()->subMinute()]);

        $this->app['auth']->forgetGuards();
        app(TenantContext::class)->clear();

        $this->postJson("/api/v1/public/estimate-approvals/{$expiredPlainToken}/verify-otp", [
            'otp_code' => $expiredLinkRes->json('data.otp_code'),
        ])->assertStatus(422)->assertJsonValidationErrors(['token']);

        // Terbitkan tautan OTP sah & lakukan verifikasi + persetujuan V1
        Sanctum::actingAs($this->saJakartaA);
        $validLinkRes = $this->postJson("/api/v1/estimate-versions/{$v1Id}/otp-link")->assertCreated();
        $validToken = $validLinkRes->json('data.token');
        $validOtp = $validLinkRes->json('data.otp_code');

        $this->app['auth']->forgetGuards();
        app(TenantContext::class)->clear();

        $this->postJson("/api/v1/public/estimate-approvals/{$validToken}/verify-otp", [
            'otp_code' => $validOtp,
        ])->assertOk();

        $this->postJson("/api/v1/public/estimate-approvals/{$validToken}/decide", [
            'decision' => 'approved',
            'notes' => 'Setuju dikerjakan sesuai V1',
        ])->assertOk();

        // Tautan sekali pakai TIDAK DAPAT digunakan ulang!
        $this->postJson("/api/v1/public/estimate-approvals/{$validToken}/decide", [
            'decision' => 'approved',
        ])->assertStatus(422);

        $this->assertTrue(WorkOrder::withoutGlobalScopes()->find($woId)->has_approved_estimate);

        // 6. WO masuk Dikerjakan -> Ada pekerjaan tambahan -> Buat V2 -> WO terkunci kembali ke Menunggu Persetujuan!
        Sanctum::actingAs($this->saJakartaA);
        $this->postJson("/api/v1/work-orders/{$woId}/transition", [
            'status' => WorkOrderStatus::InProgress->value,
        ])->assertOk();

        $v2Res = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'revision_reason' => 'Ditemukan tie rod oblak',
            'additional_items' => [
                ['item_type' => 'sparepart', 'item_name' => 'Tie Rod End Original', 'qty' => 1, 'unit_price' => 500000, 'tax_rate' => 11],
            ],
        ])->assertCreated();

        $versionsAfterV2 = collect($v2Res->json('data.versions'));
        $v2Data = $versionsAfterV2->firstWhere('version_code', 'V2');
        $v1Preserved = $versionsAfterV2->firstWhere('version_code', 'V1');

        // IMMUTABILITY CHECK: V1 wajib tetap utuh (status approved, total 777.000)!
        $this->assertSame('approved', $v1Preserved['status']);
        $this->assertEquals(777000, $v1Preserved['grand_total']);
        $this->assertEquals(1332000, $v2Data['grand_total']); // 777.000 + 555.000
        $this->assertSame(WorkOrderStatus::WaitingApproval->value, WorkOrder::withoutGlobalScopes()->find($woId)->status);
        $this->assertFalse(WorkOrder::withoutGlobalScopes()->find($woId)->has_approved_estimate);

        // 7. Pelanggan MENOLAK V2 melalui Portal -> wajib menyertakan alasan, tambahan dibatalkan, & izin kerja kembali ke V1!
        Sanctum::actingAs($this->customerUserA);
        $this->postJson("/api/v1/estimate-versions/{$v2Data['id']}/decide", [
            'decision' => 'rejected',
        ])->assertStatus(422)->assertJsonValidationErrors(['notes']);

        $this->postJson("/api/v1/estimate-versions/{$v2Data['id']}/decide", [
            'decision' => 'rejected',
            'notes' => 'Tie rod ditunda bulan depan, lanjutkan servis berkala V1 saja',
        ])->assertOk();

        $this->assertTrue(WorkOrder::withoutGlobalScopes()->find($woId)->has_approved_estimate);

        // 8. SA membuat V3 (jasa balancing murah) & mencatat konfirmasi manual tatap muka -> V1, V2, V3 ketiganya tersimpan utuh!
        Sanctum::actingAs($this->saJakartaA);
        $v3Res = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'revision_reason' => 'Pelanggan minta tambah balancing roda depan',
            'additional_items' => [
                ['item_type' => 'service', 'item_name' => 'Balancing 2 Roda', 'qty' => 1, 'unit_price' => 100000, 'tax_rate' => 11],
            ],
        ])->assertCreated();

        $v3Data = collect($v3Res->json('data.versions'))->firstWhere('version_code', 'V3');
        $this->assertCount(3, $v3Res->json('data.versions'));

        $this->postJson("/api/v1/estimate-versions/{$v3Data['id']}/manual-decision", [
            'decision' => 'approved',
            'confirmation_media' => 'in_person',
            'approver_name' => 'Andi Pratama',
            'notes' => 'Disetujui langsung di ruang tunggu pelanggan pukul 11:15 WIB',
        ])->assertOk();

        $this->assertTrue(WorkOrder::withoutGlobalScopes()->find($woId)->has_approved_estimate);

        // 9. Isolasi Lintas-Tenant: Owner Tenant B tidak dapat melihat Estimasi milik Tenant A
        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/v1/estimates/{$estimateId}")->assertNotFound();
    }

    public function test_fleet_vehicle_estimate_blocks_driver_approval_and_enforces_fleet_pic_limit(): void
    {
        [$fleetCompany, $companyCustomer, $fleetTruck, $customerRole] = app(TenantContext::class)->withoutScope(fn () => [
            FleetCompany::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->firstOrFail(),
            Customer::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('customer_code', 'CUST-0002')->firstOrFail(),
            Vehicle::withoutTenantScope()->where('tenant_id', $this->tenantA->id)->where('plate_number', 'B 9012 LOG')->firstOrFail(),
            Role::query()->where('tenant_id', $this->tenantA->id)->where('slug', 'customer')->firstOrFail(),
        ]);

        // Set batas otorisasi PIC Armada sebesar Rp 1.000.000
        app(TenantContext::class)->withoutScope(fn () => $fleetCompany->update(['approval_limit_amount' => 1000000]));

        // Buat akun Pengemudi biasa (terhubung ke customer perusahaan namun BUKAN Fleet Manager!)
        $driverUser = app(TenantContext::class)->withoutScope(function () use ($companyCustomer, $customerRole): User {
            $u = User::query()->create([
                'tenant_id' => $this->tenantA->id,
                'default_branch_id' => $this->branchJakartaA->id,
                'customer_id' => $companyCustomer->id,
                'name' => 'Supardi (Sopir Truk)',
                'email' => 'driver@nusantaralogistik.demo.test',
                'phone' => '081399990000',
                'password' => Hash::make('Password123!'),
                'status' => 'active',
                'pdp_consent_at' => now(),
                'email_verified_at' => now(),
            ]);
            $u->roles()->attach($customerRole->id, ['tenant_id' => $this->tenantA->id]);
            $u->branches()->attach($this->branchJakartaA->id, ['tenant_id' => $this->tenantA->id, 'is_primary' => true]);

            return $u;
        });

        Sanctum::actingAs($this->saJakartaA);
        $woId = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branchJakartaA->id,
            'customer_id' => $companyCustomer->id,
            'vehicle_id' => $fleetTruck->id,
            'complaint' => 'Overhaul kopling truk armada',
        ])->assertCreated()->json('data.id');

        // Estimasi V1 senilai Rp 1.665.000 (melebihi limit Rp 1.000.000)
        $v1Id = $this->postJson("/api/v1/work-orders/{$woId}/estimates", [
            'items' => [
                ['item_type' => 'sparepart', 'item_name' => 'Paket Kopling Set Canter', 'qty' => 1, 'unit_price' => 1500000, 'tax_rate' => 11],
            ],
        ])->assertCreated()->json('data.versions.0.id');

        // Pengemudi biasa WAJIB DITOLAK (403 Forbidden) menyetujui estimasi armada!
        Sanctum::actingAs($driverUser);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", [
            'decision' => 'approved',
        ])->assertForbidden();

        // PIC Fleet Manager mencoba menyetujui V1 yang melebihi batas otorisasi Rp 1.000.000 -> DITOLAK (422)!
        Sanctum::actingAs($this->fleetManagerA);
        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", [
            'decision' => 'approved',
        ])->assertStatus(422)->assertJsonValidationErrors(['grand_total']);

        // Setelah batas otorisasi dinaikkan oleh manajemen perusahaan ke Rp 2.500.000, PIC Fleet Manager BERHASIL menyetujui!
        app(TenantContext::class)->withoutScope(fn () => $fleetCompany->update(['approval_limit_amount' => 2500000]));

        $this->postJson("/api/v1/estimate-versions/{$v1Id}/decide", [
            'decision' => 'approved',
            'notes' => 'Disetujui PIC Armada untuk truk B 9012 LOG',
        ])->assertOk()->assertJsonPath('data.channel', 'fleet_portal');

        $this->assertTrue(WorkOrder::withoutGlobalScopes()->find($woId)->has_approved_estimate);
    }
}
