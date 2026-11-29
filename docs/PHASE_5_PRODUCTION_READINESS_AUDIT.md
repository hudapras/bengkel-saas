# PHASE 5A — PRODUCTION READINESS AUDIT
## Bengkel Management System (BMS SaaS)

**Tanggal Audit**: `2026-11-29`  
**Keputusan Sementara Saat Ini**: **`BLOCKED FOR PRODUCTION RELEASE`** *(Siap di Staging/Dev; menunggu perbaikan Tahap B–H serta pemenuhan prasyarat infrastruktur & kredensial live)*

---

## 1. Kondisi Aktual Modul Phase 1–4 & Database

| Area Audit | Kondisi Aktual Terverifikasi | Status |
|---|---|---|
| **Modul Fungsional Phase 1–4** | Seluruh modul P0 (Multi-Tenant, Multi-Cabang, RBAC, Pelanggan, Kendaraan, Booking/DP, Check-in, Work Order, Estimasi OTP, Mekanik Offline Sync, Inventori, Invoice/Kasir, QC, Notifikasi, Armada, Outbox Integrasi, Purchasing) dan P1/P2 (QC Lanjutan, Purchasing Lanjutan, Pengingat Servis, Laporan & Ekspor `.xlsx`/`.pdf`, Advanced Fleet Multi-Tier, Garansi Servis & Rework, Adapter WhatsApp Queue, Online Invoice Payment) telah terimplementasi. | **PASS** |
| **Status Migration & Konsistensi DB** | 25/25 file migration (`0000_01_01_000001` s/d `2026_11_29_120001`) telah tereksekusi bersih (`Ran` batch 1–13) pada MySQL `bengkel_saas`. | **PASS** |
| **Automated & Regression Tests** | `php artisan test`: **51/51 PASSED (1.096 assertions)**; `flutter analyze`: **0 issue**; `flutter test`: **4/4 PASSED**; `npm run build`: **sukses (`2.26s`)**; `<input type="number">` mentah: **0**. | **PASS** |
| **Tenant & Branch Isolation** | `ResolveTenantContext` berjalan sebelum `SubstituteBindings` (`bootstrap/app.php`), `BelongsToTenant` fail-closed aktif, `TenantStorageService` menegakkan ACL per peran/tenant, dan isolasi ekspor lintas tenant teruji. | **PASS** |
| **Konfigurasi Environment** | `.env` masih dalam mode lokal (`APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://bengkl-new.test`, `DB_PASSWORD=[EMPTY]`, `MAIL_MAILER=log`, `LOG_STACK=single`, `SESSION_ENCRYPT=false`, `SESSION_SECURE_COOKIE` belum diatur). Belum ada template terpisah `.env.staging.example` dan `.env.production.example`. | **FAIL (CRITICAL)** |
| **Domain, HTTPS, Queue, Scheduler, Storage, Email** | Scheduler terdaftar (`bookings:expire-overdue-dp`, `integrations:process-outbox`, `reminders:process-due`, `pilot:backup`), namun belum ada verifikasi daemon supervisor/cron server produksi, HTTPS/TLS domain aktif, maupun SMTP/mail provider live. | **BLOCKED (EXTERNAL)** |
| **Integrasi Eksternal & Kredensial** | `BMS_VEHICLE_INTEGRATION_DRIVER=mock`, `HttpVehicleApiClient` belum menerapkan alur OAuth2 `client_credentials` token fetch/cache; WhatsApp (`SandboxWhatsAppProvider`) & Payment Gateway (`SandboxPaymentGatewayProvider`) masih mode Sandbox tanpa kredensial produksi. | **FAIL / BLOCKED** |
| **Security Hardening** | Belum ada middleware Security Headers (HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy), `config/sanctum.php` `expiration => null`, belum ada `logout-all` token revocation, belum ada rate limiter khusus `password-reset` & `webhooks`, serta belum ada replay timestamp tolerance window pada webhook. | **NEEDS FIX (HIGH)** |
| **Backup, Retensi, & DR** | `pilot:backup` & `pilot:restore` tersedia dan terjadwal harian `02:00`, namun belum memiliki rotasi retensi otomatis, pencatatan riwayat/alert kegagalan backup, runbook 7 skenario insiden, dan pengukuran RPO/RTO uji restore aktual. | **NEEDS FIX (HIGH)** |
| **Monitoring & Observability** | Hanya tersedia `/up` bawaan Laravel; belum ada Correlation ID lintas request/log/queue/integrasi, belum ada health check terstruktur yang aman, dan belum ada dashboard metrik & alert kritis. | **NEEDS FIX (HIGH)** |
| **Performance Baseline** | Belum ada pengukuran latensi P95 aktual terhadap target PRD (`<= 2 detik` untuk 95% pencarian & halaman) dan belum diaudit indeks komposit pada tabel operasional bervolume tinggi. | **NEEDS FIX (MEDIUM)** |

---

## 2. Daftar Temuan Berdasarkan Tingkat Risiko

### A. Temuan Kritis (`CRITICAL`) — Menghalangi Production Release
1. **`P5-CRIT-01` — Konfigurasi Produksi, HTTPS, & Versioning Rilis Belum Siap**:
   - `.env` masih `APP_ENV=local`, `APP_DEBUG=true`, `DB_PASSWORD` kosong, `MAIL_MAILER=log`, tanpa HTTPS/TLS dan tanpa commit/release tag Git.
   - **Rekomendasi**: Pisahkan template konfigurasi `.env.staging.example` & `.env.production.example`, aktifkan `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `LOG_STACK=daily`, matikan `APP_DEBUG=false`, dan tetapkan prosedur release versioning.
2. **`P5-CRIT-02` — Integrasi Eksternal Live & OAuth2 Token Flow Belum Siap Produksi**:
   - `HttpVehicleApiClient` (`app/Integrations/Vehicle/HttpVehicleApiClient.php`) belum menerapkan OAuth2 `client_credentials` Bearer token exchange + cache; seluruh provider eksternal (Aplikasi Kendaraan, WhatsApp Business API, Payment Gateway) masih mode Mock/Sandbox.
   - **Rekomendasi**: Lengkapi OAuth2 `client_credentials` token manager di `HttpVehicleApiClient` (dengan pemisahan tegas mode `sandbox` vs `production`), serta blokir go-live hingga kredensial live resmi disetujui dan diuji di staging.

### B. Temuan Berisiko Tinggi (`HIGH`)
3. **`P5-HIGH-01` — Security Hardening Middleware, Token Expiry, & Webhook Replay Protection**:
   - Belum ada middleware HTTP Security Headers, `sanctum.expiration` masih `null`, reset password belum mencabut token aktif, rute `/forgot-password`, `/reset-password`, dan `/api/v1/webhooks/*` belum memakai rate limiter khusus, serta webhook belum memiliki pemeriksaan replay window berbasis timestamp.
4. **`P5-HIGH-02` — Ketiadaan Observability, Correlation ID, Health Check Aman, & Alerting**:
   - Belum ada `X-Correlation-ID` pada request/response/log/audit/queue, belum ada endpoint health check terstruktur yang aman (tanpa membocorkan kredensial/stack trace), dan belum ada agregator metrik & alert kritis.
5. **`P5-HIGH-03` — Backup Retention, Failure Alerting, & Bukti Pengukuran RPO/RTO**:
   - `PilotBackupRestoreService` belum memangkas arsip kedaluwarsa (retensi), belum mencatat status run/kegagalan ke log monitoring/alert, dan belum memiliki hasil pengukuran uji restore terpisah terhadap target RPO ≤ 24 jam & RTO ≤ 4 jam.

### C. Temuan Sedang & Rendah (`MEDIUM` / `LOW`)
6. **`P5-MED-01` — Baseline Performa P95 & Optimasi Indeks Database**:
   - Perlu skrip benchmark terukur untuk pencarian pelanggan/kendaraan, pembukaan WO, estimasi/invoice, mutasi stok, laporan, ekspor `.xlsx`/`.pdf`, dan halaman admin platform, serta penambahan indeks komposit terukur pada kolom filter & pencarian utama.
7. **`P5-MED-02` — Dokumentasi Operasional, Runbook 7 Insiden, & Prosedur Release/Rollback**:
   - Perlu penyusunan lengkap Backup & DR Runbook (7 skenario), Release & Rollback Procedure, Operational Support Manual (kategori insiden & eskalasi), dan Production Go-Live Checklist.
8. **`P5-LOW-01` — Kebijakan Penyimpanan & Penghapusan Data Pribadi (PII Retention)**:
   - Perlu dokumentasi kebijakan retensi/anonimisasi data pelanggan dan log webhook sesuai kebutuhan operasional tanpa mengklaim sertifikasi hukum formal.

---

## 3. Daftar Pekerjaan Penghalang Production Release (Blockers)

1. Penyelesaian **Tahap B** (Security Hardening: Security Headers, Token Expiry + `logout-all`, Webhook Replay & Rate Limiters, OAuth2 client credentials di `HttpVehicleApiClient`).
2. Penyelesaian **Tahap C** (Backup Retention + Monitoring Status Backup + Uji Restore Terpisah dengan bukti pengukuran RPO/RTO + 7 Runbook DR).
3. Penyelesaian **Tahap D** (Correlation ID lintas layer, Safe Health Check endpoint, Dashboard Monitoring & Alert Kritis).
4. Penyelesaian **Tahap E** (Indeks DB terukur + Benchmark Baseline P95 ≤ 2 detik).
5. Penyelesaian **Tahap F, G, & H** (Release/Rollback Procedure, Operational Support Manual, Full Regression Report, & Production Go-Live Checklist).
6. **Prasyarat Eksternal Non-Kode**: Provisioning server production/staging HTTPS + SMTP + Supervisor/Cron, kredensial live Aplikasi Kendaraan / WhatsApp Business / Payment Gateway, serta persetujuan pilot & go-live dari Pemilik Produk/Bengkel.
