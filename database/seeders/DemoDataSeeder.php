<?php

namespace Database\Seeders;

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FleetCompany;
use App\Models\Role;
use App\Models\Sparepart;
use App\Models\SparepartCategory;
use App\Models\SubscriptionBranchItem;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Services\TenantProvisioningService;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // DILARANG memasukkan data/kredensial demo ke production!
        if (app()->isProduction()) {
            return;
        }

        $provisioning = app(TenantProvisioningService::class);
        $context = app(TenantContext::class);
        $proPlan = SubscriptionPlan::query()->where('code', 'pro-multi-branch')->firstOrFail();
        $starterPlan = SubscriptionPlan::query()->where('code', 'starter-monthly')->firstOrFail();
        $superAdmin = User::query()->where('email', 'superadmin@bms-demo.test')->first();

        if (Tenant::query()->where('slug', 'bengkel-maju-jaya-demo')->exists()) {
            return;
        }

        // =========================================================================
        // TENANT A: Bengkel Maju Jaya [DEV SEED] (Multi-Cabang: 2 Cabang)
        // =========================================================================
        $provisionedA = $provisioning->createTenant([
            'code' => 'BMJ-DEMO',
            'name' => 'Bengkel Maju Jaya [DEV SEED]',
            'slug' => 'bengkel-maju-jaya-demo',
            'business_name' => 'PT Maju Jaya Otomotif (Development Seed)',
            'owner_name' => 'Budi Santoso (Owner BMJ)',
            'owner_email' => 'owner@majujaya.demo.test',
            'owner_password' => 'Password123!',
            'npwp' => '01.234.567.8-012.000',
            'email' => 'info@majujaya.demo.test',
            'phone' => '0217890123',
            'whatsapp_number' => '6281210001001',
            'address' => 'Jl. Fatmawati Raya No. 88, Cilandak',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'postal_code' => '12430',
            'branch_code' => 'JKT-SLT',
            'branch_name' => 'Cabang Jakarta Selatan (Pusat) [DEV]',
            'subscription_plan_id' => $proPlan->id,
            'subscription_status' => SubscriptionStatus::Active->value,
        ], $superAdmin);

        $tenantA = $provisionedA['tenant'];
        $branchA1 = $provisionedA['branch'];
        $subA = $provisionedA['subscription'];

        $context->withoutScope(function () use ($tenantA, $branchA1, $subA, $superAdmin): void {
            // Cabang ke-2 milik Tenant A
            $branchA2 = Branch::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'branch_code' => 'BDG-UTR',
                'name' => 'Cabang Bandung Utara [DEV]',
                'phone' => '0224567890',
                'whatsapp_number' => '6281210001002',
                'email' => 'bandung@majujaya.demo.test',
                'address' => 'Jl. Setiabudi No. 45',
                'city' => 'Bandung',
                'province' => 'Jawa Barat',
                'postal_code' => '40141',
                'timezone' => 'Asia/Jakarta',
                'is_default' => false,
                'wo_prefix' => 'WO',
                'invoice_prefix' => 'INV',
                'status' => 'active',
            ]);

            SubscriptionBranchItem::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'subscription_id' => $subA->id,
                'branch_id' => $branchA2->id,
                'status' => SubscriptionStatus::Active->value,
                'starts_at' => now(),
                'ends_at' => $subA->ends_at,
                'activated_by' => $superAdmin?->id,
            ]);

            $rolesA = Role::query()->where('tenant_id', $tenantA->id)->pluck('id', 'slug');

            $fleetA = FleetCompany::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'code' => 'FLT-LOGISTIK-01',
                'name' => 'PT Nusantara Logistik Armada [DEV]',
                'npwp' => '02.999.888.7-011.000',
                'email' => 'armada@nusantaralogistik.demo.test',
                'phone' => '0215550199',
                'address' => 'Kawasan Industri Pulogadung, Jakarta Timur',
                'status' => 'active',
            ]);

            $customerIndividualA = Customer::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA1->id,
                'customer_code' => 'CUST-0001',
                'customer_type' => 'individual',
                'name' => 'Andi Pratama [DEV]',
                'phone' => '081290001111',
                'email' => 'customer@majujaya.demo.test',
                'address' => 'Jl. Kemang Timur No. 12',
                'city' => 'Jakarta Selatan',
                'notes' => 'Data pelanggan development seed.',
                'status' => 'active',
                'pdp_consent_at' => now(),
            ]);

            $customerCompanyA = Customer::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA1->id,
                'fleet_company_id' => $fleetA->id,
                'customer_code' => 'CUST-0002',
                'customer_type' => 'company',
                'name' => 'PT Nusantara Logistik Armada [DEV]',
                'phone' => '0215550199',
                'email' => 'pic-fleet@majujaya.demo.test',
                'address' => 'Kawasan Industri Pulogadung',
                'city' => 'Jakarta Timur',
                'notes' => 'Akun korporat armada development seed.',
                'status' => 'active',
                'pdp_consent_at' => now(),
            ]);

            // Buat akun staf & portal untuk seluruh role di Tenant A
            $staffDefinitions = [
                ['name' => 'Rina Wijaya (Manager) [DEV]', 'email' => 'manager@majujaya.demo.test', 'role' => RoleSlug::Manager->value, 'branches' => [$branchA1->id, $branchA2->id], 'default' => $branchA1->id],
                ['name' => 'Dimas Saputra (SA Cabang JKT) [DEV]', 'email' => 'sa@majujaya.demo.test', 'role' => RoleSlug::ServiceAdvisor->value, 'branches' => [$branchA1->id], 'default' => $branchA1->id],
                ['name' => 'Hendra Kurniawan (Mekanik) [DEV]', 'email' => 'mechanic@majujaya.demo.test', 'role' => RoleSlug::Mechanic->value, 'branches' => [$branchA1->id], 'default' => $branchA1->id],
                ['name' => 'Tono Gudang [DEV]', 'email' => 'warehouse@majujaya.demo.test', 'role' => RoleSlug::Warehouse->value, 'branches' => [$branchA1->id], 'default' => $branchA1->id],
                ['name' => 'Siti Kasir [DEV]', 'email' => 'cashier@majujaya.demo.test', 'role' => RoleSlug::Cashier->value, 'branches' => [$branchA1->id], 'default' => $branchA1->id],
                ['name' => 'Andi Pratama (Pelanggan) [DEV]', 'email' => 'pelanggan@majujaya.demo.test', 'role' => RoleSlug::Customer->value, 'branches' => [$branchA1->id], 'default' => $branchA1->id, 'customer_id' => $customerIndividualA->id],
                ['name' => 'Bagus PIC Armada [DEV]', 'email' => 'fleet@majujaya.demo.test', 'role' => RoleSlug::FleetManager->value, 'branches' => [$branchA1->id], 'default' => $branchA1->id, 'fleet_company_id' => $fleetA->id, 'customer_id' => $customerCompanyA->id],
            ];

            foreach ($staffDefinitions as $idx => $def) {
                $user = User::query()->create([
                    'tenant_id' => $tenantA->id,
                    'default_branch_id' => $def['default'],
                    'customer_id' => $def['customer_id'] ?? null,
                    'fleet_company_id' => $def['fleet_company_id'] ?? null,
                    'name' => $def['name'],
                    'email' => $def['email'],
                    'phone' => '0813000010'.($idx + 1),
                    'password' => Hash::make('Password123!'),
                    'status' => 'active',
                    'pdp_consent_at' => now(),
                    'email_verified_at' => now(),
                ]);

                $user->roles()->attach($rolesA[$def['role']], ['tenant_id' => $tenantA->id]);

                foreach ($def['branches'] as $bIdx => $bId) {
                    $user->branches()->attach($bId, [
                        'tenant_id' => $tenantA->id,
                        'is_primary' => $bIdx === 0,
                    ]);
                }
            }

            $vtMobil = VehicleType::query()->where('code', 'mobil')->firstOrFail();
            $vtMotor = VehicleType::query()->where('code', 'motor')->firstOrFail();
            $vtTruk = VehicleType::query()->where('code', 'truk')->firstOrFail();

            Vehicle::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'customer_id' => $customerIndividualA->id,
                'external_vehicle_id' => 'EXT-VEH-BMJ-001',
                'vehicle_type_id' => $vtMobil->id,
                'plate_number' => 'B 1234 ABC',
                'vin' => 'MHKM5EA3JPK000101',
                'brand' => 'Toyota',
                'model' => 'Kijang Innova Zenix',
                'production_year' => 2024,
                'color' => 'Hitam Metalik',
                'engine_number' => 'M20A-100991',
                'transmission' => 'cvt',
                'fuel_type' => 'hybrid',
                'current_odometer' => 24500,
                'integration_status' => 'synced',
                'last_synced_at' => now(),
                'notes' => 'Kendaraan demo mobil pribadi.',
            ]);

            Vehicle::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'customer_id' => $customerIndividualA->id,
                'vehicle_type_id' => $vtMotor->id,
                'plate_number' => 'B 4567 XYZ',
                'vin' => 'MH1KF7110PK000202',
                'brand' => 'Honda',
                'model' => 'Vario 160',
                'production_year' => 2023,
                'color' => 'Putih Matte',
                'engine_number' => 'KF71E-200881',
                'transmission' => 'cvt',
                'fuel_type' => 'bensin',
                'current_odometer' => 12300,
                'integration_status' => 'local_only',
                'notes' => 'Kendaraan demo motor pribadi.',
            ]);

            Vehicle::withoutTenantScope()->create([
                'tenant_id' => $tenantA->id,
                'customer_id' => $customerCompanyA->id,
                'fleet_company_id' => $fleetA->id,
                'external_vehicle_id' => 'EXT-VEH-BMJ-003',
                'vehicle_type_id' => $vtTruk->id,
                'plate_number' => 'B 9012 LOG',
                'vin' => 'MHMFE74P5PK000303',
                'brand' => 'Mitsubishi Fuso',
                'model' => 'Canter FE 74 HD',
                'production_year' => 2022,
                'color' => 'Kuning',
                'engine_number' => '4V21-300771',
                'transmission' => 'manual',
                'fuel_type' => 'diesel',
                'current_odometer' => 88400,
                'integration_status' => 'synced',
                'last_synced_at' => now(),
                'notes' => 'Truk operasional armada demo.',
            ]);

            // Katalog Suku Cadang & Saldo Awal Gudang Cabang (Phase 2C)
            $catOli = SparepartCategory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'code' => 'CAT-OLI',
                'name' => 'Oli & Pelumas',
            ]);
            $catRem = SparepartCategory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'code' => 'CAT-REM',
                'name' => 'Sistem Pengereman',
            ]);

            $partOli = Sparepart::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'category_id' => $catOli->id,
                'sku' => 'OLI-5W30-4L',
                'barcode' => '8991002003001',
                'name' => 'Oli Mesin Full Synthetic 5W-30 4L',
                'brand' => 'TMO Synthetic',
                'unit' => 'galon',
                'cost_price' => 310000,
                'selling_price' => 420000,
                'default_min_stock' => 5,
            ]);

            $partKampas = Sparepart::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'category_id' => $catRem->id,
                'sku' => 'BRK-PAD-ZNX',
                'barcode' => '8991002003002',
                'name' => 'Kampas Rem Depan Innova Zenix',
                'brand' => 'Toyota Genuine Parts',
                'unit' => 'set',
                'cost_price' => 380000,
                'selling_price' => 525000,
                'default_min_stock' => 3,
            ]);

            $seedOwnerId = User::withoutGlobalScopes()->where('tenant_id', $tenantA->id)->value('id');

            $invOli = \App\Models\BranchInventory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA1->id,
                'sparepart_id' => $partOli->id,
                'qty_on_hand' => 20,
                'qty_reserved' => 0,
                'min_stock' => 5,
                'average_cost' => 310000,
                'rack_location' => 'RAK-A1',
            ]);

            \App\Models\StockMovement::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA1->id,
                'branch_inventory_id' => $invOli->id,
                'sparepart_id' => $partOli->id,
                'movement_number' => 'SMV-JKTSLT-SEED-0001',
                'movement_type' => 'opening_balance',
                'qty_change' => 20,
                'reserved_change' => 0,
                'qty_before' => 0,
                'qty_after' => 20,
                'reserved_before' => 0,
                'reserved_after' => 0,
                'unit_cost' => 310000,
                'performed_by' => $seedOwnerId,
                'notes' => 'Saldo stok awal seeder pengembangan.',
                'occurred_at' => now(),
            ]);

            $invKampas = \App\Models\BranchInventory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA1->id,
                'sparepart_id' => $partKampas->id,
                'qty_on_hand' => 8,
                'qty_reserved' => 0,
                'min_stock' => 3,
                'average_cost' => 380000,
                'rack_location' => 'RAK-B2',
            ]);

            \App\Models\StockMovement::withoutGlobalScopes()->create([
                'tenant_id' => $tenantA->id,
                'branch_id' => $branchA1->id,
                'branch_inventory_id' => $invKampas->id,
                'sparepart_id' => $partKampas->id,
                'movement_number' => 'SMV-JKTSLT-SEED-0002',
                'movement_type' => 'opening_balance',
                'qty_change' => 8,
                'reserved_change' => 0,
                'qty_before' => 0,
                'qty_after' => 8,
                'reserved_before' => 0,
                'reserved_after' => 0,
                'unit_cost' => 380000,
                'performed_by' => $seedOwnerId,
                'notes' => 'Saldo stok awal seeder pengembangan.',
                'occurred_at' => now(),
            ]);
        });

        // =========================================================================
        // TENANT B: Bengkel Sentosa Motor [DEV SEED] (Untuk Uji Cross-Tenant!)
        // =========================================================================
        $provisionedB = $provisioning->createTenant([
            'code' => 'BSM-DEMO',
            'name' => 'Bengkel Sentosa Motor [DEV SEED]',
            'slug' => 'bengkel-sentosa-motor-demo',
            'business_name' => 'CV Sentosa Otomotif Surabaya (Development Seed)',
            'owner_name' => 'Wahyu Hidayat (Owner BSM)',
            'owner_email' => 'owner@sentosamotor.demo.test',
            'owner_password' => 'Password123!',
            'email' => 'admin@sentosamotor.demo.test',
            'phone' => '0318889900',
            'whatsapp_number' => '6281230003001',
            'address' => 'Jl. Ahmad Yani No. 120',
            'city' => 'Surabaya',
            'province' => 'Jawa Timur',
            'postal_code' => '60235',
            'branch_code' => 'SBY-PST',
            'branch_name' => 'Cabang Surabaya Pusat [DEV]',
            'subscription_plan_id' => $starterPlan->id,
            'subscription_status' => SubscriptionStatus::Trial->value,
        ], $superAdmin);

        $tenantB = $provisionedB['tenant'];
        $branchB1 = $provisionedB['branch'];

        $context->withoutScope(function () use ($tenantB, $branchB1): void {
            $custB = Customer::withoutTenantScope()->create([
                'tenant_id' => $tenantB->id,
                'branch_id' => $branchB1->id,
                'customer_code' => 'CUST-0001',
                'customer_type' => 'individual',
                'name' => 'Dewi Lestari Surabaya [DEV]',
                'phone' => '081355559999',
                'email' => 'dewi@sentosamotor.demo.test',
                'address' => 'Jl. Darmo Permai III',
                'city' => 'Surabaya',
                'status' => 'active',
                'pdp_consent_at' => now(),
            ]);

            $vtMobil = VehicleType::query()->where('code', 'mobil')->firstOrFail();

            Vehicle::withoutTenantScope()->create([
                'tenant_id' => $tenantB->id,
                'customer_id' => $custB->id,
                'vehicle_type_id' => $vtMobil->id,
                'plate_number' => 'L 8899 SBY',
                'vin' => 'MHRGK5850PK999888',
                'brand' => 'Honda',
                'model' => 'HR-V RS',
                'production_year' => 2024,
                'color' => 'Merah',
                'transmission' => 'cvt',
                'fuel_type' => 'bensin',
                'current_odometer' => 9100,
                'integration_status' => 'local_only',
            ]);
        });
    }
}
