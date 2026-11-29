# PHASE 6A — GROWTH AND USAGE ASSESSMENT
## Bengkel Management System (BMS SaaS)

**Tanggal Pengukuran**: `2026-11-29`

---

## 1. Snapshot Data Operasional Aktual (`bengkel_saas`)

Sesuai prinsip Phase 6 (*"Jika data belum tersedia, buat instrumentasi terlebih dahulu. Jangan mengarang metrik"*), berikut adalah hasil pengukuran **aktual** pada database saat ini (lingkungan pra-produksi/staging):

| Indikator | Nilai Aktual Terukur | Sumber Data |
|---|---|---|
| Total Tenant / Tenant Aktif | `2` / `2` | `tenants` |
| Total Cabang | `3` | `branches` |
| Pengguna Aktif | `10` | `users` |
| Total Pelanggan & Kendaraan | `3` pelanggan / `4` kendaraan | `customers`, `vehicles` |
| Volume WO, Invoice, Pembayaran, & Mutasi Stok (Produksi) | `0` *(belum ada trafik produksi live)* | `work_orders`, `invoices`, `payments`, `stock_movements` |
| Total File & Foto Privat | `0` berkas (`0` bytes) | `tenant_files` |
| Queue Backlog / Failed Jobs | `0` / `0` | `jobs`, `failed_jobs` |

---

## 2. Instrumentasi yang Telah Dibangun

- [PlatformUsageAnalyticsService.php](file:///c:/laragon/www/bengkl-new/app/Services/Platform/PlatformUsageAnalyticsService.php) & endpoint `GET /api/v1/platform/usage` (khusus Super Admin) kini mengumpulkan metrik real-time per tenant: cabang terpakai vs batas paket, pengguna aktif vs batas paket, WO 30 hari & total, invoice aktif, pembayaran, mutasi stok, jumlah file & pemakaian storage (MB), outbox dead-letter, serta mode WhatsApp.
- [SystemObservabilityService.php](file:///c:/laragon/www/bengkl-new/app/Services/Observability/SystemObservabilityService.php) memantau HTTP error rate 5xx, slow requests (> 2 detik), DB latency, backlog queue, scheduler heartbeat, dan status backup.

---

## 3. Analisis Bottleneck & Risiko Pertumbuhan (Prioritas Berbasis Arsitektur)

- **Bottleneck Teknis Potensial saat Skala > 50 Tenant**:
  1. Ekspor Excel/PDF bervolume besar (>10.000 baris) saat ini bersifat sinkron; perlu antrean asinkron bila volume transaksi meningkat.
  2. Queue `database` dan cache `database` memadai untuk 1–30 bengkel; di atas 50 bengkel aktif serentak disarankan migrasi driver ke **Redis** tanpa mengubah kode aplikasi.
- **Bottleneck Operasional**:
  1. Input WO walk-in membutuhkan pencarian pelanggan & kendaraan cepat (ditangani di Tahap D via `GET /api/v1/quick-lookup`).
  2. Onboarding tenant baru & aktivasi bertahap fitur berbayar membutuhkan kontrol tanpa redeploy (ditangani di Tahap C via `FeatureFlagService`).
- **Biaya Terbesar yang Diantisipasi**: Pesan WhatsApp Business API berbasis percakapan (*conversation-based pricing*), biaya MDR Payment Gateway (ditanggung merchant bengkel pada arsitektur *direct merchant settlement*), dan penyimpanan objek foto check-in/QC bila tidak dikompresi/diarsipkan.
