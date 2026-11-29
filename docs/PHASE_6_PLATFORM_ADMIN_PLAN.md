# PHASE 6C — PLATFORM ADMINISTRATION IMPROVEMENT PLAN
## Bengkel Management System (BMS SaaS)

---

## 1. Kapabilitas Admin Platform yang Sudah Tersedia & Baru Ditambahkan

1. **Dashboard Kesehatan & Monitoring**: `/platform/monitoring` & `GET /api/v1/platform/observability` (11 metrik operasional + 7 alert kritis).
2. **Instrumentasi Penggunaan & Kapasitas per Tenant**: `GET /api/v1/platform/usage` ([PlatformUsageAnalyticsService.php](file:///c:/laragon/www/bengkl-new/app/Services/Platform/PlatformUsageAnalyticsService.php)) menampilkan jumlah cabang vs limit, pengguna aktif vs limit, volume transaksi, storage (MB), outbox dead-letter, dan mode WhatsApp per tenant.
3. **Feature Flag Peluncuran Bertahap**: Tabel `tenant_feature_flags` + [FeatureFlagService.php](file:///c:/laragon/www/bengkl-new/app/Services/Platform/FeatureFlagService.php) + `GET/PUT /api/v1/platform/feature-flags` (global default + override per tenant + audit log).
4. **Suspend & Reaktivasi Aman + Audit Trail**: Seluruh tindakan Super Admin dicatat ke `audit_logs`.

---

## 2. Definisi Kebijakan Paket & Batas Penggunaan (Draft Persetujuan Produk)

| Parameter Paket | Starter | Growth | Enterprise / Multi-Cabang | Perilaku Saat Batas Tercapai |
|---|---|---|---|---|
| **Batas Cabang (`max_branches`)** | 1 | 3 | 10+ (Custom) | Pembuatan cabang baru diblokir dengan pesan upgrade; cabang eksisting tetap normal. |
| **Batas Pengguna (`max_users`)** | 10 | 30 | 100+ | Penambahan staf baru diblokir; akun eksisting tetap dapat login. |
| **Batas Penyimpanan (`storage_limit_mb`)** | 2.048 MB (2 GB) | 10.240 MB (10 GB) | 51.200 MB (50 GB) | Peringatan lunak di 80% & 95%; tidak pernah menghapus data/foto lama secara sepihak. |
| **Kebijakan Langganan Habis** | Read-only + ekspor data tetap terbuka (`BMS_ALLOW_READONLY_WHEN_EXPIRED=true`) | Sama | Sama | **Data bisnis milik tenant TIDAK pernah dikunci total atau dihapus** tanpa kebijakan resmi yang disetujui. |
| **Upgrade / Downgrade** | Instan (pro-rata) | Instan (pro-rata) | Penjadwalan akhir siklus | Downgrade ditolak jika jumlah cabang/pengguna aktif melebihi batas paket tujuan hingga disesuaikan tenant. |
