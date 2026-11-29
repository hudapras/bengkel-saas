# Laporan Audit Kesiapan Pilot — PHASE 3 (`PHASE_3_READINESS_AUDIT.md`)

**Proyek**: Bengkel Management System (BMS SaaS)  
**Tanggal Audit**: 2026-11-29  
**Cakupan Audit**: Fondasi Phase 1, Seluruh Modul Operasional Phase 2A–2H (Web, REST API `/api/v1`, Database MySQL, Integrasi Outbox & Webhook Sandbox, serta Aplikasi Mobile Flutter `mobile/`).  
**Status Kesiapan Teknis Aplikasi**: **`READY FOR PILOT`** *(Secara teknis & fungsional siap dijalankan pada lingkungan pilot; aktivasi server produksi/domain publik menunggu penyediaan infrastruktur oleh pemilik bengkel — lihat butir `BLOCKED` pada bagian Infrastruktur).*

---

## 1. Checklist Audit Infrastruktur

| Komponen | Status | Bukti & Catatan Teknis |
| :--- | :---: | :--- |
| Database connection (`MySQL 8.0+`) | **`PASS`** | Teruji penuh pada `bengkel_saas` & `bengkel_saas_test` dengan penguncian transaksi (`SELECT ... FOR UPDATE`) dan konstrain `CHECK` anti-stok negatif. |
| Konfigurasi environment variable | **`PASS`** | Terpusat pada `.env` & `config/bms.php` (`BMS_CURRENCY=IDR`, `BMS_TIMEZONE=Asia/Jakarta`, driver integrasi, disk privat, batas percobaan). |
| Queue worker dan scheduler | **`PASS`** | Job `RetryVehicleIntegrationEventJob` & `DispatchServiceHistoryOutboxJob` terdaftar; scheduler `routes/console.php` menjalankan `bookings:expire-overdue-dp` & `integrations:process-outbox` setiap 5 menit. |
| Penyimpanan foto dan dokumen | **`PASS`** | `TenantStorageService` menyimpan seluruh foto check-in, bukti transfer, dan foto mekanik secara privat pada `storage/app/private/tenants/{tenant_uuid}/...` (tidak terekspos di `public/`). |
| Logging dan error monitoring | **`PASS`** | Halaman `/integrations` & `GET /api/v1/pilot/monitoring` memantau **11 indikator operasional pilot** (`app/api errors`, `failed_jobs`, `pending_integrations`, `failed_webhooks`, `service_history_synced`, `login_activity`, `photo_upload_failures`, `stock_discrepancies`, `unbalanced_invoices`, `problematic_payments`) dengan masking `[REDACTED]` otomatis untuk password/token/OTP/secret. |
| Backup otomatis & prosedur restore | **`PASS`** | Command terjadwal `php artisan pilot:backup` menyimpan arsip logis utuh (seluruh baris tabel bisnis + berkas privat base64 + checksum SHA-256) dan `php artisan pilot:restore {path} --verify-only / --force` telah teruji memulihkan data & berkas secara atomik; SOP `mysqldump` penuh tersedia di `docs/PHASE_3_ROLLBACK_PLAN.md`. |
| Environment staging & production publik | **`BLOCKED`** | Aplikasi berjalan pada workspace lokal (`c:\laragon\www\bengkl-new`). Provisioning VPS/cloud staging & production membutuhkan server dan akses SSH dari tim infrastruktur/pemilik bengkel. |
| HTTPS, domain & jadwal cron OS produksi | **`BLOCKED`** | Membutuhkan nama domain resmi bengkel pilot, sertifikat TLS/SSL (Let's Encrypt/Cloudflare), serta pemasangan `supervisor` & `crontab` pada server Linux target. |

---

## 2. Checklist Audit Keamanan

| Komponen | Status | Bukti & Catatan Teknis |
| :--- | :---: | :--- |
| Tenant isolation | **`PASS`** | `TenantScope` (*fail-closed*), `ResolveTenantContext` sebelum `SubstituteBindings`, `TenantRule`, dan isolasi berkas/ekspor CSV teruji lintas 2 tenant berbeda. |
| Branch isolation | **`PASS`** | `BranchScope` dan Policy membatasi staf hanya pada cabang yang ditugaskan (`branch_user`); Owner dapat memantau lintas cabang. |
| RBAC seluruh 9 peran | **`PASS`** | `Super Admin`, `Owner`, `Manager`, `Service Advisor`, `Mekanik`, `Petugas Gudang`, `Kasir`, `Pelanggan`, dan `Fleet Manager` ditegakkan di Web & API. |
| Perlindungan endpoint API | **`PASS`** | Autentikasi `Laravel Sanctum` Bearer Token + middleware `tenant.context`, `tenant.user`, dan `subscription.writable`. |
| Validasi input & standarisasi angka | **`PASS`** | FormRequest ketat + komponen `<x-ui.number-input>` & `NormalizeIndonesianNumbers` di Web serta `IndonesianNumberInputFormatter` di Flutter mencegah salah ketik kelebihan nol. |
| Rate limiting endpoint sensitif | **`PASS`** | Limiter `login` (8/menit), `otp-approval` (10/menit), dan `api` (120/menit) aktif di `AppServiceProvider`. |
| OTP & tautan persetujuan sementara | **`PASS`** | Token acak 64 karakter di-hash SHA-256 + OTP 6 digit di-hash bcrypt, batas 5 percobaan anti-*brute force*, dan *single-use* (`used_at`). |
| Masa kedaluwarsa tautan | **`PASS`** | Divalidasi ketat terhadap `expires_at` baik pada tautan undangan pengguna maupun tautan persetujuan estimasi OTP. |
| Audit log *immutable* | **`PASS`** | Model `AuditLog` memblokir `UPDATE` dan `DELETE` secara permanen. |
| Penyimpanan kredensial & secret | **`PASS`** | `TenantDpSetting::$hidden` menyembunyikan `webhook_secret`; verifikasi webhook memakai `hash_equals` HMAC-SHA256. |
| Akses file berdasarkan tenant & hak akses | **`PASS`** | Pengunduhan via `/tenant-files/{uuid}` memverifikasi kecocokan `tenant_id` dan menolak akses lintas-tenant. |

---

## 3. Checklist Audit Operasional End-to-End

| Modul Operasional | Status | Catatan Kesiapan |
| :--- | :---: | :--- |
| Booking & Walk-in | **`PASS`** | Penguncian kuota slot per jam cabang anti-*double booking* & registrasi cepat *walk-in*. |
| DP Booking (Tunai, Transfer Manual, Sandbox PG) | **`PASS`** | Bukti transfer masuk `waiting_verification`, verifikasi Kasir, sesi Sandbox PG + Webhook HMAC idempoten, & proteksi bayar terlambat. |
| Check-in Kendaraan & Inspeksi | **`PASS`** | Snapshot checklist per jenis kendaraan, foto multi-sudut privat, & deteksi penurunan odometer. |
| Work Order 12-Tab & State Machine | **`PASS`** | 9 status resmi PRD dengan gerbang persetujuan estimasi, kelulusan QC, serah terima, dan pelunasan/tempo. |
| Estimasi Ber-versi & Persetujuan | **`PASS`** | Versi `V1, V2, V3` *append-only* + approval via Portal, Mobile, Link OTP, & Konfirmasi Manual SA. |
| Penugasan & Log Kerja Mekanik | **`PASS`** | Pembatasan visibilitas khusus WO penugasan, pencatatan durasi, foto temuan, & konversi ke revisi estimasi. |
| Suku Cadang, Pembelian (PO/GRN) & Stok Cabang | **`PASS`** | Reservasi otomatis, konsumsi WO, retur, PO & GRN bertahap/penuh, transfer cabang 2 tahap, & Stock Opname berpersetujuan Manager. |
| Quality Control (QC) & Serah Terima | **`PASS`** | Siklus *rework* jika gagal QC; otomatis `ready_for_pickup` saat lulus; serah terima memperbarui odometer keluar & menutup WO. |
| Invoice, Pembayaran Bertahap, Tempo & Refund | **`PASS`** | Alokasi DP otomatis, multi-metode bayar, *Void & Reissue* tanpa hapus fisik, cetak A4 & struk termal 80mm. |
| Notifikasi & WhatsApp Manual | **`PASS`** | Pencatatan 6 momen penting beserta tautan pesan `https://wa.me/62...` dinamis. |
| Laporan Operasional P0 & Rekonsiliasi | **`PASS`** | 7 laporan P0 akurat (DP tanpa invoice dipisahkan sebagai kewajiban; Laba Kotor Suku Cadang berlabel jelas) + CLI `pilot:reconcile`. |
| Manajemen Armada (Fleet) | **`PASS`** | Otorisasi `pic_approver` vs `driver`/`viewer`, limit persetujuan personal & perusahaan, serta rekap tagihan gabungan. |
| Aplikasi Mobile Flutter (`mobile/`) | **`PASS`** | Ruang kerja Mekanik (*offline draft queue* idempoten `client_draft_uuid`) & Portal Pelanggan/PIC Armada lulus `flutter analyze` & `flutter test`. |
| Integrasi Riwayat Servis Kendaraan | **`PASS`** | `IntegrationOutbox` otomatis saat WO selesai (non-blocking saat gangguan) + antrean retry terjadwal. |
| Pembayaran Online Produksi (Live PG) | **`NOT APPLICABLE`** | Sesuai batasan ruang lingkup Phase 3, mode produksi Payment Gateway sengaja dinonaktifkan sebelum verifikasi merchant & persetujuan pemilik bengkel. |
