# PHASE 6B — CAPACITY & SCALABILITY REPORT
## Bengkel Management System (BMS SaaS)

---

## 1. Evaluasi Arsitektur Multi-Tenant Saat Ini

| Komponen | Kondisi Saat Ini | Kapasitas Estimasi | Rekomendasi Peningkatan Bertahap |
|---|---|---|---|
| **Database & Index** | MySQL 8.0 tunggal dengan `tenant_id` scoping + 6 indeks komposit Phase 5E pada `customers`, `vehicles`, `work_orders`, `invoices`, `stock_movements`. | Hingga ~100 tenant / ~1 juta baris transaksi dengan P95 < 2s. | Pertahankan **single logical database**. **Jangan** terapkan sharding, microservices, atau multi-database sebelum metrik CPU/IOPS DB melewati 70% secara konsisten. |
| **Queue & Worker** | `QUEUE_CONNECTION=database` dengan retry terbatas & idempotency. | Memadai untuk 1–30 tenant aktif. | Beralih ke **Redis** (`QUEUE_CONNECTION=redis`) + pisahkan worker Supervisor untuk antrean `default`, `notifications`, dan `integrations` saat backlog > 200 job/menit. |
| **Storage Foto & Dokumen** | Disk privat lokal (`BMS_PRIVATE_DISK=local`) disajikan lewat `TenantStorageService`. | Terbatas ukuran volume server tunggal. | Beralih ke **S3-compatible Object Storage privat** (`BMS_PRIVATE_DISK=s3`) saat total berkas > 50 GB atau saat menjalankan > 1 instance web server. |
| **Ekspor Berat (`.xlsx`/`.pdf`)** | Sinkron via `ReportExportService` (native OpenXML & PDF). | Cepat (< 2s) untuk < 5.000 baris. | Aktifkan feature flag `async_heavy_export` untuk memproses ekspor > 5.000 baris lewat Queue + notifikasi tautan unduhan privat. |
| **Cache & Invalidasi** | Cache database untuk telemetry, OAuth2 token, & Feature Flags (terisolasi per `tenant_id`). | Memadai untuk skala awal. | Beralih ke Redis saat trafik API > 50 req/detik; setiap kunci cache WAJIB menyertakan `tenant_id` untuk mencegah kebocoran lintas tenant. |
| **Rate Limiting** | Limiter berlapis (`login`, `otp-approval`, `password-reset`, `webhooks`, `api`). | Melindungi dari abuse & noisy-neighbor awal. | Tambahkan quota rate limit per paket langganan bila API publik pihak ketiga dibuka. |
