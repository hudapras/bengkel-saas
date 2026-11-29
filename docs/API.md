# Spesifikasi REST API & Kontrak Integrasi — Bengkel Management System

Dokumen ini mendefinisikan standar komunikasi REST API (`/api/v1`) untuk **Aplikasi Mobile Flutter** (Mekanik, Pelanggan, Fleet Manager), **Tautan Persetujuan Estimasi Publik Berpengaman OTP**, **Webhook Payment Gateway**, serta **Kontrak Adapter Integrasi Aplikasi Kendaraan**.

---

## 1. Standar Protokol, Keamanan, & Format Respons

### 1.1 Header Wajib
| Header | Kondisi | Nilai / Kegunaan |
| :--- | :--- | :--- |
| `Accept` | Wajib semua request | `application/json` |
| `Authorization` | Wajib endpoint terproteksi | `Bearer <sanctum_personal_access_token>` |
| `X-Branch-ID` | Opsional / Multi-cabang | UUID cabang aktif (divalidasi terhadap `tenant_id` & penugasan user) |
| `Idempotency-Key` | Wajib mutasi finansial & sync | UUID v4 unik dari klien untuk mencegah pemrosesan transaksi ganda |
| `Accept-Language` | Default | `id` (Bahasa Indonesia) |

### 1.2 Amplop Respons JSON Standar
**Respons Sukses (`200 OK` / `201 Created`):**
```json
{
  "success": true,
  "message": "Data work order berhasil dimuat.",
  "data": { ... },
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 42,
    "request_id": "019372a0-8f1b-7000-9000-1a2b3c4d5e6f"
  }
}
```

**Respons Gagal Validasi / Aturan Bisnis (`422 Unprocessable Entity` / `403 Forbidden`):**
```json
{
  "success": false,
  "error_code": "ESTIMATE_NOT_APPROVED",
  "message": "Work Order tidak dapat masuk status Dikerjakan sebelum estimasi disetujui pelanggan.",
  "errors": {},
  "meta": {
    "request_id": "019372a0-8f1b-7000-9000-1a2b3c4d5e6f"
  }
}
```

---

## 2. Endpoint REST API v1 Phase 1 (Terimplementasi & Aktif)

Seluruh endpoint di bawah ini tersedia dengan prefix `/api/v1` dan dilindungi oleh rate limiter `throttle:api`, autentikasi `auth:sanctum`, serta `ResolveTenantContext`:

### 2.1 Autentikasi (`/api/v1/auth`)
| Method | Endpoint | Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | Publik (`throttle:login`) | Login email + password + `device_name`; mengembalikan Bearer Token Sanctum, profil user, role, permission, dan tenant. |
| `POST` | `/api/v1/auth/logout` | `auth:sanctum` | Mencabut token perangkat saat ini & mencatat ke `audit_logs`. |
| `GET` | `/api/v1/auth/me` | `auth:sanctum` | Mengambil profil pengguna aktif, tenant, permission, dan `active_branch_id`. |

### 2.2 Tenant & Platform Super Admin
| Method | Endpoint | Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/tenant` | Tenant User | Melihat profil bengkel milik tenant aktif. |
| `PUT` | `/api/v1/tenant` | `tenant_profile.update` | Memperbarui profil bengkel, NPWP, tarif PPN, zona waktu, & sakelar integrasi. |
| `GET` | `/api/v1/tenants` | Super Admin (`platform.admin`) | Daftar seluruh tenant pada platform scope (pencarian & filter status). |
| `POST` | `/api/v1/tenants` | Super Admin (`platform.admin`) | Registrasi & provisioning tenant baru lengkap dengan cabang utama, role standar, & akun Owner. |

### 2.3 Manajemen Cabang (`/api/v1/branches`)
| Method | Endpoint | Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/branches` | `branches.view` | Daftar cabang (Owner melihat seluruh cabang tenant; staf melihat cabang yang ditugaskan). |
| `POST` | `/api/v1/branches` | `branches.create` | Menambah cabang baru (divalidasi terhadap kuota paket langganan). |
| `GET` | `/api/v1/branches/{id}` | `BranchPolicy::view` | Detail cabang dalam tenant yang sama. |
| `PUT` | `/api/v1/branches/{id}` | `BranchPolicy::update` | Memperbarui informasi cabang & pengaturan default. |
| `PATCH` | `/api/v1/branches/{id}/status` | `BranchPolicy::update` | Mengaktifkan atau menonaktifkan cabang (`active` / `inactive`). |

### 2.4 Manajemen Pengguna & Role (`/api/v1/users` & `/api/v1/roles`)
| Method | Endpoint | Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/users` | `users.view` | Daftar pengguna tenant (pencarian & filter `role`, `branch_id`). |
| `POST` | `/api/v1/users` | `users.create` | Menambah pengguna baru beserta role & penugasan cabang. |
| `GET` | `/api/v1/users/{id}` | `UserPolicy::view` | Detail pengguna (terisolasi per tenant). |
| `PUT` | `/api/v1/users/{id}` | `UserPolicy::update` | Memperbarui profil, role, cabang, atau status pengguna. |
| `DELETE` | `/api/v1/users/{id}` | `UserPolicy::delete` | Menonaktifkan pengguna tanpa menghapus riwayat transaksi/audit. |
| `GET` | `/api/v1/roles` | `roles.view` | Daftar role & permission granular dalam tenant aktif. |
| `POST` | `/api/v1/roles` | `roles.manage` | Membuat role kustom baru pada tenant. |
| `PUT` | `/api/v1/roles/{id}` | `roles.manage` | Memperbarui daftar permission pada role tenant (selain Owner). |

### 2.5 Pelanggan, Kendaraan, Pengaturan Jenis Kendaraan & Audit (`/api/v1/*`)
| Method | Endpoint | Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/customers` | `CustomerPolicy::viewAny` | Daftar pelanggan (pencarian nama/telepon & filter `individual`/`company`). |
| `POST` | `/api/v1/customers` | `customers.create` | Menambahkan pelanggan baru. |
| `GET` | `/api/v1/customers/{id}` | `CustomerPolicy::view` | Detail pelanggan beserta daftar kendaraan terkait. |
| `PUT` | `/api/v1/customers/{id}` | `customers.update` | Memperbarui data pelanggan. |
| `GET` | `/api/v1/customers/export` | `customers.view` | Mengunduh ekspor CSV pelanggan terisolasi per tenant (tetap diizinkan saat masa tenggang). |
| `GET` | `/api/v1/vehicles` | `VehiclePolicy::viewAny` | Daftar kendaraan (pencarian `plate_number`, `vin`, merek, pemilik). |
| `POST` | `/api/v1/vehicles` | `vehicles.create` | Mendaftarkan kendaraan baru (validasi duplikasi plat & VIN dalam tenant). |
| `GET` | `/api/v1/vehicles/{id}` | `VehiclePolicy::view` | Detail kendaraan lengkap beserta status verifikasi odometer & integrasi. |
| `PUT` | `/api/v1/vehicles/{id}` | `vehicles.update` | Memperbarui kendaraan (mencatat riwayat kepemilikan & menandai penurunan odometer). |
| `GET` | `/api/v1/vehicles/export` | `vehicles.view` | Mengunduh ekspor CSV kendaraan terisolasi per tenant. |
| `GET` | `/api/v1/vehicle-types` | `vehicle_types.view` | Daftar konfigurasi jenis kendaraan (`Mobil`, `Motor`, `Truk`) per tenant. |
| `PUT` | `/api/v1/vehicle-types/{id}/settings` | `vehicle_types.manage` | Memperbarui status aktif, interval pengingat servis, & item checklist jenis kendaraan. |
| `GET` | `/api/v1/integrations/vehicles/search` | `integrations.view` | Pencarian kendaraan melalui `VehicleIntegrationService` (Mock/HTTP Provider). |
| `GET` | `/api/v1/integrations/vehicles/{externalId}` | `integrations.view` | Mengambil detail kendaraan eksternal berdasarkan `external_vehicle_id`. |
| `POST` | `/api/v1/integrations/vehicles/{vehicle}/register-request` | `integrations.manage` | Mengirim permintaan registrasi kendaraan ke aplikasi kendaraan & mencatat `integration_events`. |
| `POST` | `/api/v1/integrations/vehicles/{vehicle}/odometer-request` | `integrations.manage` | Mengirim permintaan pembaruan odometer ke aplikasi kendaraan. |
| `GET` | `/api/v1/audit-logs` | `audit_logs.view` / Platform | Daftar rekam jejak audit immutable sesuai cakupan pengguna. |

---

## 3. Endpoint Aplikasi Mobile — Role Mekanik (`/api/v1/mechanic` — Rencana Phase 2 & 4)

> [!IMPORTANT]
> Seluruh endpoint mekanik dilindungi oleh `MechanicScope` & `WorkOrderPolicy`: mekanik **hanya** dapat melihat dan memodifikasi Work Order yang secara eksplisit ditugaskan kepadanya (`mechanic_assignments.mechanic_id = auth()->id()`) pada cabangnya.

| Method | Endpoint | Deskripsi |
| :---: | :--- | :--- |
| `GET` | `/api/v1/mechanic/dashboard` | Ringkasan tugas hari ini (Menunggu Mulai, Sedang Dikerjakan, Menunggu Part, Selesai Hari Ini). |
| `GET` | `/api/v1/mechanic/tasks` | Daftar penugasan WO aktif milik mekanik (filter status, pencarian plat nomor / No. WO). |
| `GET` | `/api/v1/mechanic/work-orders/{wo_uuid}` | Detail lengkap WO teknis: keluhan pelanggan, hasil check-in, daftar pekerjaan disetujui, checklist inspeksi, status part, riwayat catatan & foto. |
| `POST` | `/api/v1/mechanic/assignments/{assignment_id}/start` | Memulai pengerjaan WO (divalidasi backend: **wajib estimasi telah disetujui**). Mencatat waktu mulai. |
| `POST` | `/api/v1/mechanic/assignments/{assignment_id}/pause` | Menjeda waktu pengerjaan beserta alasan (misal istirahat / tunggu konfirmasi). |
| `POST` | `/api/v1/mechanic/assignments/{assignment_id}/complete` | Menandai tugas mekanik selesai & siap masuk tahap `Quality Control`. |
| `POST` | `/api/v1/mechanic/work-orders/{wo_uuid}/inspections` | Menyimpan/memperbarui checklist inspeksi kendaraan (`client_draft_uuid` didukung). |
| `POST` | `/api/v1/mechanic/work-orders/{wo_uuid}/logs` | Menambahkan catatan pekerjaan teknis atau temuan kerusakan tambahan (memicu notifikasi ke SA untuk revisi estimasi). |
| `POST` | `/api/v1/mechanic/work-orders/{wo_uuid}/photos` | Mengunggah foto pengerjaan/kerusakan (`multipart/form-data`, disimpan ke storage privat tenant). |
| `POST` | `/api/v1/mechanic/work-orders/{wo_uuid}/part-requests` | Mengajukan permintaan suku cadang ke Petugas Gudang / Service Advisor. |
| `POST` | `/api/v1/mechanic/sync-batch` | **Sinkronisasi Draft Offline**: Mengirim kumpulan log waktu, checklist, dan catatan yang tersimpan secara lokal saat koneksi bengkel lemah secara idempoten berbasis `client_draft_uuid`. |

---

## 4. Endpoint Aplikasi Mobile & Portal — Pelanggan (`/api/v1/customer`)

| Method | Endpoint | Deskripsi |
| :---: | :--- | :--- |
| `GET` | `/api/v1/customer/vehicles` | Daftar kendaraan milik pelanggan beserta odometer terakhir & pengingat riwayat servis. |
| `GET` | `/api/v1/customer/vehicles/{vehicle_uuid}/history` | Riwayat servis lengkap kendaraan di bengkel. |
| `GET` | `/api/v1/customer/branches` | Daftar cabang bengkel aktif beserta jadwal jam operasional & ketersediaan slot booking. |
| `POST` | `/api/v1/customer/bookings` | Membuat booking servis baru; jika cabang mewajibkan DP, mengembalikan informasi tagihan DP / tautan Payment Gateway. |
| `PATCH` | `/api/v1/customer/bookings/{booking_uuid}/reschedule` | Mengubah jadwal servis sesuai ketersediaan slot. |
| `POST` | `/api/v1/customer/bookings/{booking_uuid}/cancel` | Membatalkan booking dengan alasan. |
| `GET` | `/api/v1/customer/work-orders` | Daftar servis aktif & riwayat WO milik pelanggan (status real-time). |
| `GET` | `/api/v1/customer/work-orders/{wo_uuid}` | Detail progres WO, hasil inspeksi, foto kendaraan, versi estimasi aktif, dan status kesiapan ambil. |
| `POST` | `/api/v1/customer/estimates/{version_uuid}/decide` | Menyetujui (`approved`) atau menolak (`rejected`) versi estimasi aktif beserta catatan. |
| `GET` | `/api/v1/customer/invoices` | Daftar invoice pelanggan beserta status pembayaran & unduh PDF resmi. |

---

## 5. Endpoint Aplikasi Mobile & Portal — Fleet Manager (`/api/v1/fleet`)

| Method | Endpoint | Deskripsi |
| :---: | :--- | :--- |
| `GET` | `/api/v1/fleet/dashboard` | Ringkasan armada perusahaan: kendaraan sedang diservis, estimasi menunggu persetujuan PIC, total tagihan berjalan. |
| `GET` | `/api/v1/fleet/vehicles` | Daftar seluruh kendaraan perusahaan beserta riwayat servis & status pengerjaan. |
| `GET` | `/api/v1/fleet/work-orders` | Daftar WO seluruh kendaraan armada perusahaan. |
| `POST` | `/api/v1/fleet/estimates/{version_uuid}/decide` | **Khusus PIC Penanggung Jawab (`can_approve_estimate = true`)**: Menyetujui atau menolak estimasi kendaraan armada. Pengemudi biasa otomatis ditolak (`403 Forbidden`). |
| `GET` | `/api/v1/fleet/invoices` | Daftar tagihan per Work Order untuk perusahaan armada beserta jatuh tempo. |

---

## 6. Endpoint Persetujuan Sementara Berpengaman OTP (`/api/v1/public/approvals`)

Digunakan ketika Service Advisor mengirimkan tautan persetujuan estimasi kepada pelanggan melalui WhatsApp/Email tanpa mengharuskan pelanggan instal aplikasi terlebih dahulu:

| Method | Endpoint | Deskripsi |
| :---: | :--- | :--- |
| `GET` | `/api/v1/public/approvals/{token}` | Menampilkan ringkasan terbatas estimasi (nama bengkel, plat tersamar sebagian, nomor versi) & status masa berlaku tautan. |
| `POST` | `/api/v1/public/approvals/{token}/request-otp` | Mengirimkan kode OTP 6 digit ke kontak pelanggan terdaftar (dilindungi *rate limiter* ketat). |
| `POST` | `/api/v1/public/approvals/{token}/verify-and-decide` | Memverifikasi OTP sekaligus mencatat persetujuan/penolakan ke `estimate_approvals` lengkap dengan waktu, versi estimasi, kanal `otp_link`, IP, dan User-Agent. |

---

## 7. Kontrak Integrasi Aplikasi Kendaraan Eksternal

Karena struktur API Aplikasi Kendaraan eksisting belum dipublikasikan, sistem menerapkan **Clean Adapter Pattern** tanpa mengarang struktur proprietary eksternal di dalam kode inti bisnis.

### 7.1 Interface Internal (`App\Contracts\VehiclePlatformAdapterInterface`)
```php
interface VehiclePlatformAdapterInterface
{
    public function searchVehicles(Tenant $tenant, VehicleSearchCriteriaDTO $criteria): Collection;
    public function getVehicleByExternalId(Tenant $tenant, string $externalVehicleId): ?ExternalVehicleDTO;
    public function getOwnerDetails(Tenant $tenant, string $externalOwnerId): ?ExternalOwnerDTO;
    public function registerVehicle(Tenant $tenant, RegisterExternalVehicleDTO $payload): ExternalVehicleDTO;
    public function syncOdometer(Tenant $tenant, string $externalVehicleId, int $odometer, CarbonInterface $recordedAt): SyncResultDTO;
    public function syncServiceStatus(Tenant $tenant, ServiceStatusEventDTO $event): SyncResultDTO;
    public function syncServiceHistory(Tenant $tenant, ServiceHistoryEventDTO $event): SyncResultDTO;
}
```

### 7.2 Endpoint Webhook Masuk & Mock Server
- **Inbound Webhook dari Aplikasi Kendaraan**: `POST /api/v1/webhooks/vehicle-platform/{tenant_uuid}`
  - Wajib menyertakan tanda tangan HMAC / Bearer OAuth2 token dan `event_id` unik.
  - Disimpan ke `integration_events` (`direction = inbound`); jika `event_uuid` sudah pernah diproses, langsung mengembalikan `200 OK` (Idempotent Ack) tanpa pemrosesan ulang.
- **Mock API Internal (Khusus Development & QA Phase 5)**: `/api/mock/vehicle-platform/*`
  - Menyimulasikan respons pencarian kendaraan, data pemilik, registrasi kendaraan baru, kegagalan jaringan (untuk menguji *local cache fallback* & *queue retry*), serta pengiriman webhook masuk.

---

## 8. Kontrak Webhook Payment Gateway (DP Booking)

- **Inbound Webhook**: `POST /api/v1/webhooks/payment-gateway/{provider}/{tenant_uuid}`
- **Keamanan & Ketahanan**:
  1. Verifikasi signature kriptografis menggunakan secret key milik tenant yang didekripsi hanya di memori server (`tenant_payment_gateways`).
  2. Pemeriksaan `provider_transaction_id` & `event_uuid` secara idempoten.
  3. Pembaruan status `booking_payments` (`pending` → `success` / `failed` / `expired`) dan `bookings.dp_payment_status` secara atomik di dalam transaksi terkunci.
