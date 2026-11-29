# PHASE 8J — PRODUCT ROADMAP LANJUTAN (POST-V2)
## Bengkel Management System (BMS SaaS)

**Prinsip**: Roadmap ini bersifat **usulan terukur untuk persetujuan Pemilik Produk** — setiap fase berikutnya hanya dimulai setelah kriteria keberhasilan fase sebelumnya terbukti dengan data aktual.

---

## Peta Jalan Bertahap

### Gelombang 1 — Stabilisasi Produksi & Pilot Lapangan (Bulan 1–2)
1. Initial Git release (`v1.0.0-rc1`), provisioning server Staging/Produksi HTTPS + Redis + SMTP + Supervisor + Cron.
2. Pemasangan kredensial live (Aplikasi Kendaraan OAuth2, WhatsApp Business Cloud API disetujui Meta, Payment Gateway merchant).
3. Pilot operasional nyata 1 bengkel (2 cabang) selama 30–60 hari + pengumpulan baseline aktual (`PlatformUsageAnalyticsService`, `pilot:reconcile`, feedback pengguna).

### Gelombang 2 — Aktivasi Terkendali V2 & UX Pilot (Bulan 3–4)
1. Aktivasi feature flag `v2_fleet_analytics` (`V2-13`) & UI analitik armada pada bengkel B2B pilot.
2. Uji coba internal `v2_ai_assistant` (`V2-14` Sandbox) + antarmuka feedback mekanik (`accepted`/`corrected`/`rejected`).
3. Evaluasi holdout `V2-12` Perkiraan Stok menggunakan data historis nyata 60–90 hari pertama (aktifkan hanya jika terbukti akurat).
4. Penyederhanaan UX hasil temuan pilot (autocomplete `quick-lookup`, QR/Barcode gudang, kompresi foto Flutter).

### Gelombang 3 — Ekspansi Ekosistem & Skalabilitas Menengah (Bulan 5–6+)
1. Integrasi Akuntansi (Jurnal/Accurate) via Outbox Adapter berdasarkan permintaan bengkel aktif.
2. Aktivasi `V2-16` Pemesanan Pemasok bersama minimal 1 distributor suku cadang live.
3. Migrasi berkas privat ke S3 Object Storage + Async Heavy Export Queue (`async_heavy_export`) saat > 30–50 bengkel aktif.
4. Evaluasi ulang `V2-15` OBD/IoT & GPS **hanya** jika ada mitra hardware, persetujuan biaya, dan kerangka consent lokasi yang jelas.
5. Refaktor terukur `ReportingService` & `InvoiceService` (`TD-01`) + persiapan OpenAPI Partner API bila ada permintaan mitra.
