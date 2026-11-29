<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\VehicleType;
use App\Support\RbacCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CoreFoundationSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Permissions & Platform Role (Super Admin)
        $superAdminRole = RbacCatalog::syncPermissionsAndPlatformRole();

        // 2. Master Vehicle Types (Mobil, Motor, Truk)
        $vehicleTypes = [
            [
                'code' => 'mobil',
                'name' => 'Mobil',
                'description' => 'Kendaraan penumpang roda empat (Sedan, MPV, SUV, Hatchback, EV).',
                'default_service_interval_km' => 10000,
                'default_service_interval_months' => 6,
                'default_checklist_config' => [
                    'Oli Mesin & Filter Oli',
                    'Sistem Pengereman & Minyak Rem',
                    'Kondisi Aki & Kelistrikan',
                    'Tekanan & Ketebalan Ban',
                    'Suspensi & Kaki-Kaki',
                    'AC & Filter Kabin',
                ],
            ],
            [
                'code' => 'motor',
                'name' => 'Motor',
                'description' => 'Kendaraan roda dua (Matic, Bebek, Sport, Motor Listrik).',
                'default_service_interval_km' => 4000,
                'default_service_interval_months' => 3,
                'default_checklist_config' => [
                    'Oli Mesin & Oli Gardan',
                    'CVT / Rantai & Gir',
                    'Kampas Rem Depan & Belakang',
                    'Busi & Filter Udara',
                    'Kelistrikan & Lampu',
                ],
            ],
            [
                'code' => 'truk',
                'name' => 'Truk',
                'description' => 'Kendaraan niaga & angkutan berat (Light Truck, Box, Dump Truck, Fleet).',
                'default_service_interval_km' => 15000,
                'default_service_interval_months' => 4,
                'default_checklist_config' => [
                    'Sistem Rem Angin / Hidrolik',
                    'Oli Mesin Diesel & Filter Solar',
                    'Sistem Kemudi & Gardan',
                    ' Daun Per & Sasis',
                    'Ban Ganda & Tekanan Angin',
                    'Lampu Isyarat & Keselamatan',
                ],
            ],
        ];

        foreach ($vehicleTypes as $vt) {
            VehicleType::query()->updateOrCreate(
                ['code' => $vt['code']],
                array_merge($vt, ['is_system' => true])
            );
        }

        // 3. Master Subscription Plans
        $plans = [
            [
                'code' => 'starter-monthly',
                'name' => 'Paket Starter (1 Cabang)',
                'description' => 'Cocok untuk bengkel independen dengan 1 cabang operasional.',
                'billing_cycle' => 'monthly',
                'price' => 299000,
                'price_per_extra_branch' => 150000,
                'max_branches' => 1,
                'max_users' => 10,
                'trial_days' => 14,
                'features' => ['Work Order & Estimasi', 'Inventori Dasar', 'Invoice & Kasir', 'WhatsApp Manual'],
            ],
            [
                'code' => 'pro-multi-branch',
                'name' => 'Paket Pro Multi-Cabang',
                'description' => 'Untuk jaringan bengkel berkembang hingga 5 cabang & dukungan armada.',
                'billing_cycle' => 'monthly',
                'price' => 799000,
                'price_per_extra_branch' => 125000,
                'max_branches' => 5,
                'max_users' => 50,
                'trial_days' => 14,
                'features' => ['Multi-Cabang & Transfer Stok', 'Fleet Management', 'Integrasi Kendaraan', 'Laporan Lengkap & Ekspor'],
            ],
            [
                'code' => 'enterprise-yearly',
                'name' => 'Paket Enterprise Tahunan',
                'description' => 'Kapasitas cabang besar untuk jaringan bengkel korporasi & kemitraan armada.',
                'billing_cycle' => 'yearly',
                'price' => 8490000,
                'price_per_extra_branch' => 1000000,
                'max_branches' => 25,
                'max_users' => null,
                'trial_days' => 30,
                'features' => [' hingga 25 Cabang', 'Pengguna Tanpa Batas', 'API & Webhook Penuh', 'Audit & Prioritas SLA'],
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(
                ['code' => $plan['code']],
                array_merge($plan, ['is_active' => true])
            );
        }

        // 4. Super Admin Account (Hanya menggunakan password env pada production; dilarang kredensial default di production)
        if (app()->isProduction()) {
            $prodEmail = env('BMS_SUPERADMIN_EMAIL');
            $prodPassword = env('BMS_SUPERADMIN_PASSWORD');

            if ($prodEmail && $prodPassword) {
                $superAdmin = User::query()->updateOrCreate(
                    ['email' => $prodEmail],
                    [
                        'tenant_id' => null,
                        'name' => 'Platform Super Admin',
                        'password' => Hash::make($prodPassword),
                        'status' => 'active',
                        'email_verified_at' => now(),
                        'pdp_consent_at' => now(),
                    ]
                );
                $superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id => ['tenant_id' => null]]);
            }

            return;
        }

        // Development / Testing Super Admin
        $devSuperAdmin = User::query()->updateOrCreate(
            ['email' => 'superadmin@bms-demo.test'],
            [
                'tenant_id' => null,
                'name' => 'Super Admin Platform [DEV SEED]',
                'phone' => '081100000001',
                'password' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
                'pdp_consent_at' => now(),
            ]
        );
        $devSuperAdmin->roles()->sync([$superAdminRole->id => ['tenant_id' => null]]);
    }
}
