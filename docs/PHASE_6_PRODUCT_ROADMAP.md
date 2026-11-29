# PHASE 6G — PRODUCT LIFECYCLE, API VERSIONING, & ROADMAP
## Bengkel Management System (BMS SaaS)

---

## 1. Kebijakan Versioning & Deprecation API

- **Versioning**: Seluruh endpoint aktif berada di bawah prefix `/api/v1/*`. Perubahan *breaking* (penghapusan field, perubahan tipe data, perubahan semantik status) **wajib** dirilis pada `/api/v2/*` tanpa memutus `/api/v1/*`.
- **Deprecation Policy**: Endpoint lama yang akan dihentikan wajib diumumkan minimal **90 hari sebelumnya**, mengembalikan header `Deprecation: true` dan `Sunset: <RFC 8594 date>`, serta dipantau trafiknya sebelum dihapus.
- **Peluncuran Bertahap (Feature Flags)**: Fitur baru yang berisiko tinggi (seperti `async_heavy_export`, integrasi akuntansi, atau mode provider baru) dirilis di balik [FeatureFlagService.php](file:///c:/laragon/www/bengkl-new/app/Services/Platform/FeatureFlagService.php) untuk 1–2 tenant pilot terlebih dahulu sebelum diaktifkan global.

---

## 2. Proses Pengukuran Dampak Fitur Pasca-Rilis

Sebuah fitur **tidak dianggap berhasil hanya karena sudah ter-deploy**. Setiap rilis utama wajib dievaluasi pada hari ke-14 dan ke-30 setelah aktif di produksi menggunakan:
1. **Adopsi**: Persentase tenant & cabang aktif yang menggunakan fitur (`PlatformUsageAnalyticsService`).
2. **Efisiensi Operasional**: Penurunan waktu proses (mis. durasi pembuatan WO, waktu persetujuan estimasi, rasio pembayaran lunas).
3. **Kualitas & Stabilitas**: Rasio error 5xx, `failed_jobs`, jumlah tiket insiden SEV-1/SEV-2 terkait fitur tersebut.

---

## 3. Roadmap Lanjutan Berbasis Dampak, Biaya, & Urgensi

| Horizon | Inisiatif Prioritas | Alasan Bisnis | Kriteria Keberhasilan |
|---|---|---|---|
| **Q1 (Pasca Go-Live Pilot)** | 1. Aktivasi produksi server HTTPS + Redis + SMTP + Live WA/PG<br>2. UAT lapangan & scan QR/Barcode SKU/WO<br>3. Kompresi foto sisi klien Flutter | Menuntaskan operasional bengkel pilot nyata dengan stabilitas penuh | Availability >= 99,5%, P95 <= 2s, 0 kebocoran tenant |
| **Q2 (Skala 10–50 Bengkel)** | 1. Ekspor laporan berat asinkron via Queue (`async_heavy_export`)<br>2. Migrasi berkas privat ke S3-compatible Object Storage<br>3. Integrasi Akuntansi (Jurnal/Accurate) | Menurunkan beban memori web server & menjawab permintaan rekonsiliasi keuangan bengkel | 100% ekspor > 5.000 baris sukses tanpa timeout; jurnal tersinkron otomatis |
| **Q3 (Skala > 50 Bengkel / Enterprise)** | 1. SSO OIDC korporasi untuk grup bengkel besar<br>2. Ekspor/integrasi e-Faktur PKP<br>3. Load test konkuren skala 300 VU & evaluasi Read Replica bila CPU DB > 70% | Membuka segmen jaringan bengkel multi-cabang & armada besar | Onboarding grup enterprise < 1 hari; P95 tetap <= 2s |
