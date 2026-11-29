# Laporan Implementasi PHASE 1 — FOUNDATION

**Proyek**: Bengkel Management System (BMS SaaS)  
**Tanggal Penyelesaian**: 28 November 2026  
**Status Fase**: **SELESAI & LULUS SELURUH ACCEPTANCE CRITERIA**

---

## 1. Modul yang Sudah Selesai

1. **Fondasi Proyek & Arsitektur Modular (`Laravel 13.44.1` + `PHP 8.5.11` + `MySQL 8`)**:
   - Pemisahan tegas antara `Controllers` (Web & API v1), `Services`, `Models` (+ `Scopes` & `Concerns`), `Requests`, `Resources`, `Middleware`, `Policies`, `Integrations`, `Jobs`, `Mail`, dan `Exceptions`.
2. **Arsitektur Multi-Tenant Terisolasi (`BelongsToTenant` & `ResolveTenantContext`)**:
   - Isolasi berbasis `tenant_id` yang bersifat *fail-closed* pada database query, validasi `TenantRule`, otorisasi Policy, penyimpanan berkas privat (`TenantStorageService`), hingga ekspor CSV.
3. **Manajemen Multi-Cabang (`BranchService`)**:
   - Tambah/ubah/detail cabang, pengaktifan/penonaktifan cabang, cabang utama (*default*), penugasan multi-cabang ke staf (`branch_user`), pemilih cabang aktif di Topbar & header `X-Branch-ID`, serta validasi kuota cabang sesuai paket langganan.
4. **Autentikasi, Manajemen Pengguna & Undangan (`AuthService` & `UserManagementService`)**:
   - Login, Logout, Forgot Password, Reset Password, Change Password, sesi web & token API Laravel Sanctum (`v4.5.0`), pencarian/filter pengguna, penonaktifan pengguna tanpa merusak riwayat, serta fitur undangan email bertautan token bermasa berlaku (`user_invitations`).
5. **Role & Permission Granular (`RbacCatalog` & `RolePermissionService`)**:
   - 9 role utama (`Super Admin`, `Owner Bengkel`, `Manager Bengkel`, `Service Advisor`, `Mekanik`, `Petugas Gudang`, `Kasir`, `Pelanggan`, `Fleet Manager`) + pembuatan role kustom tenant, menu sidebar dinamis, dan otorisasi penuh di sisi backend.
6. **Pengaturan Jenis Kendaraan & Katalog Jasa Dasar (`VehicleTypeSettingService`)**:
   - Pengaturan `Mobil`, `Motor`, dan `Truk` terisolasi per tenant (`tenant_vehicle_types`), aktivasi/penonaktifan tanpa menghilangkan kendaraan historis, interval pengingat servis (km & bulan), konfigurasi item checklist, serta katalog jasa per jenis kendaraan (`vehicle_services`).
7. **Manajemen Pelanggan & Fondasi Armada (`CustomerService`)**:
   - Master pelanggan `Individual` dan `Company` (terhubung ke struktur dasar `fleet_companies`), pencarian nama/telepon, filter jenis pelanggan, riwayat kendaraan terkait, dan ekspor CSV.
8. **Manajemen Kendaraan (`VehicleService`)**:
   - Master kendaraan dengan `uuid` & `external_vehicle_id` permanen, pencarian `plate_number`/VIN/pemilik, pencegahan duplikasi dalam satu tenant, pencatatan riwayat perpindahan pemilik/plat (`customer_vehicle_histories`), serta penanda otomatis `odometer_needs_verification` apabila odometer baru lebih kecil dari nilai sebelumnya.
9. **Fondasi Integrasi Aplikasi Kendaraan (`VehicleIntegrationService`)**:
   - `VehicleIntegrationInterface`, `MockVehicleProvider`, `HttpVehicleApiClient` (siap kontrak OAuth 2.0 / OIDC tanpa SSO palsu), pencatatan `integration_events`, dan mekanisme retry antrean melalui `RetryVehicleIntegrationEventJob`.
10. **Audit Log Immutable & Fondasi Langganan (`AuditLogger` & `SubscriptionService`)**:
    - Pencatatan otomatis aktivitas sensitif (login, logout, perubahan user/role, tenant, cabang, pelanggan, kendaraan, konfigurasi, & akses platform dengan tujuan `purpose`) yang dilindungi dari modifikasi/penghapusan.
    - Pengelolaan `subscription_plans`, `subscriptions`, dan `subscription_branch_items` termasuk aktivasi manual Super Admin dan mode *read-only* (baca & ekspor tetap diizinkan, mutasi baru diblokir) ketika langganan berakhir.
11. **Panel Super Admin Platform & Dashboard Role-Aware Tenant**:
    - Antarmuka SaaS responsif berbahasa Indonesia menggunakan Blade reusable components, Tailwind CSS v4, dan Alpine.js, menampilkan data aktual dari database MySQL.

---

## 2. Database yang Sudah Dibuat

Seluruh skema berhasil dimigrasikan dari database kosong (`php artisan migrate:fresh --seed`) mencakup **20 tabel aktif**:
- **Platform & Tenant**: `tenants`, `branches`, `subscription_plans`, `subscriptions`, `subscription_branch_items`
- **Auth & RBAC**: `users`, `branch_user`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `permissions`, `roles`, `permission_role`, `role_user`, `user_invitations`
- **Master Operasional**: `vehicle_types`, `tenant_vehicle_types`, `vehicle_services`, `fleet_companies`, `customers`, `vehicles`, `customer_vehicle_histories`
- **Sistem, Integrasi & Penyimpanan**: `audit_logs`, `integration_events`, `tenant_files`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`

Seeder (`CoreFoundationSeeder` & `DemoDataSeeder`) mem-provision Super Admin, seluruh role & permission, 3 jenis kendaraan, 3 paket langganan, serta 2 tenant demo berbeda (*Bengkel Maju Jaya* dengan 2 cabang dan *Bengkel Sentosa Motor* dengan 1 cabang) lengkap dengan pengaman yang menolak seeding kredensial demo di environment `production`.

---

## 3. Endpoint REST API `/api/v1` yang Sudah Tersedia

- **Auth**: `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`
- **Tenant & Platform**: `GET /api/v1/tenant`, `PUT /api/v1/tenant`, `GET /api/v1/tenants` *(Super Admin)*, `POST /api/v1/tenants` *(Super Admin)*
- **Branches**: `GET /api/v1/branches`, `POST /api/v1/branches`, `GET /api/v1/branches/{branch}`, `PUT /api/v1/branches/{branch}`, `PATCH /api/v1/branches/{branch}/status`
- **Users**: `GET /api/v1/users`, `POST /api/v1/users`, `GET /api/v1/users/{id}`, `PUT /api/v1/users/{id}`, `DELETE /api/v1/users/{id}`
- **Roles**: `GET /api/v1/roles`, `POST /api/v1/roles`, `PUT /api/v1/roles/{id}`
- **Customers**: `GET /api/v1/customers`, `POST /api/v1/customers`, `GET /api/v1/customers/{customer}`, `PUT /api/v1/customers/{customer}`, `GET /api/v1/customers/export`
- **Vehicles**: `GET /api/v1/vehicles`, `POST /api/v1/vehicles`, `GET /api/v1/vehicles/{vehicle}`, `PUT /api/v1/vehicles/{vehicle}`, `GET /api/v1/vehicles/export`
- **Vehicle Types**: `GET /api/v1/vehicle-types`, `PUT /api/v1/vehicle-types/{id}/settings`
- **Vehicle Integration**: `GET /api/v1/integrations/vehicles/search`, `GET /api/v1/integrations/vehicles/{externalId}`, `POST /api/v1/integrations/vehicles/{vehicle}/register-request`, `POST /api/v1/integrations/vehicles/{vehicle}/odometer-request`
- **Audit Logs**: `GET /api/v1/audit-logs`

---

## 4. Role dan Permission

- **Scope Platform (`Super Admin`)**: `platform.dashboard`, `tenants.view`, `tenants.manage`, `subscription_plans.manage`, `platform.subscriptions.manage`, `platform.audit_logs.view`.
- **Scope Tenant (`Owner`, `Manager`, `Service Advisor`, `Mekanik`, `Petugas Gudang`, `Kasir`, `Pelanggan`, `Fleet Manager`)**: 24 permission granular (`dashboard.view`, `tenant_profile.*`, `branches.*`, `users.*`, `roles.*`, `customers.*`, `vehicles.*`, `vehicle_types.*`, `integrations.*`, `subscriptions.view`, `audit_logs.view`, `reports.view`, `settings.manage`).

---

## 5. Hasil Pengujian Otomatis (PHPUnit on MySQL)

Seluruh rangkaian pengujian dijalankan pada database MySQL nyata (`bengkel_saas_test`):
- **Total Test Suites**: 5 berkas Feature & Security Test (`19 pengujian`, `165 assertions`)
- **Status Akhir**: **100% LULUS (`19 passed, 0 failed`)**
  - `DatabaseAndSeederTest` (2 pengujian)
  - `AuthenticationAndInvitationTest` (4 pengujian)
  - `TenantIsolationSecurityTest` (3 pengujian komprehensif lintas-tenant)
  - `BranchAndRbacAuthorizationTest` (3 pengujian akses cabang, role, & platform scope)
  - `CustomerVehicleIntegrationAndSubscriptionTest` (4 pengujian CRUD, anomali odometer, integrasi & retry job, kedaluwarsa langganan, immutability audit log)
  - `WebInterfaceAndSecurityTest` (2 pengujian end-to-end halaman Web Super Admin & Tenant)

---

## 6. Hasil Pengujian Tenant Isolation

Pengujian keamanan menggunakan **Tenant A (`Bengkel Maju Jaya`)** dan **Tenant B (`Bengkel Sentosa Motor`)** membuktikan bahwa:
1. Daftar data (`GET`) pada Web maupun REST API `/api/v1/*` tidak pernah menampilkan data milik tenant lain.
2. Manipulasi parameter ID di URL (`GET/PUT/DELETE` pada cabang, pengguna, role, pelanggan, atau kendaraan milik Tenant B oleh Tenant A) diblokir sepenuhnya (`404 Not Found` / `403 Forbidden`) tanpa mengubah satu pun baris database Tenant B.
3. Percobaan pemalsuan `tenant_id` di body request (`POST`) diblokir `403 Forbidden`, dan percobaan mengaitkan `customer_id` lintas-tenant pada pendaftaran kendaraan ditolak oleh `TenantRule` (`422 Unprocessable Entity`).
4. Pengunduhan berkas privat logo milik Tenant B oleh Tenant A diblokir `403 Forbidden`.
5. Ekspor CSV pelanggan & kendaraan oleh Tenant A terbukti 100% bersih dari baris data Tenant B.

---

## 7 & 8. Bug yang Ditemukan & Diperbaiki Selama QA Phase 1

| No | Temuan Bug Saat Pengujian | Akar Masalah | Perbaikan yang Diterapkan | Status |
| :-: | :--- | :--- | :--- | :---: |
| 1 | Error `Call to undefined method Controller::authorize()` pada controller API/Web | Kerangka dasar `Controller` di Laravel 13 tidak menyertakan trait `AuthorizesRequests` secara bawaan | Menambahkan `AuthorizesRequests` dan `ValidatesRequests` pada `App\Http\Controllers\Controller` | **Diperbaiki & Terverifikasi** |
| 2 | Potensi kegagalan Route Model Binding (`404` palsu) karena urutan middleware | Secara default `SubstituteBindings` memiliki prioritas lebih tinggi daripada middleware kustom, sehingga berjalan sebelum `ResolveTenantContext` mengisi `TenantContext` | Mendaftarkan `$middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class)` di `bootstrap/app.php` | **Diperbaiki & Terverifikasi** |
| 3 | Pencarian kendaraan pada `MockVehicleProvider` belum mencocokkan kolom `brand` & `model` | Filter array hanya memeriksa plat, VIN, ID eksternal, dan nama pemilik | Menambahkan pencocokan `brand` dan `model` pada `MockVehicleProvider::searchVehicles()` | **Diperbaiki & Terverifikasi** |

---

## 9. Fitur yang Belum Selesai (Cakupan Fase Berikutnya Sesuai Roadmap)

Sesuai pembagian tahapan PRD (dilarang membangun modul fase lanjut sebelum Phase 1 lulus), fitur berikut dijadwalkan pada fase selanjutnya:
- **Phase 2 (Operational MVP)**: Booking & slot jadwal, Vehicle Check-in, Work Order (9 status), Checklist Inspeksi operasional & foto pengerjaan, Estimasi ber-versi & persetujuan OTP, Penugasan Mekanik, Master Suku Cadang & Inventori (reservasi vs konsumsi), Invoice & Pembayaran, serta template WhatsApp Manual per transaksi.
- **Phase 3 (Advanced Operations)**: Purchasing (PO & GRN), Transfer Stok Antar Cabang, Fleet Management penuh, DP Booking & Payment Gateway Adapter, serta Laporan & Ekspor Excel/PDF lengkap.
- **Phase 4–6**: Aplikasi Mobile Flutter (`mobile/`), Webhook sinkronisasi penuh Aplikasi Kendaraan, serta Load Testing & Deployment Production Checklist.

---

## 10. Persiapan Menuju PHASE 2 (Operational MVP)

Fondasi Phase 1 telah menyiapkan seluruh prasyarat teknis untuk Phase 2:
- Konteks `tenant_id` dan `branch_id` aktif siap diwariskan langsung ke tabel `bookings`, `work_orders`, `estimates`, `inspections`, `spareparts`, `branch_stocks`, dan `invoices`.
- Master `customers`, `vehicles`, `tenant_vehicle_types` (beserta konfigurasi checklist JSON), dan `vehicle_services` (katalog jasa dasar) sudah tersedia dan terisi untuk langsung dipakai saat pembuatan Booking, Check-in, dan Estimasi Work Order.
