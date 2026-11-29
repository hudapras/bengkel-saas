# PHASE 8I — TECHNICAL DEBT & ARCHITECTURE REVIEW REPORT
## Bengkel Management System (BMS SaaS)

---

## 1. Kondisi Arsitektur & Dependensi Aktual (Terverifikasi)

- **Dependensi Sangat Ramping (Risiko Upgrade Rendah)**:
  - Backend (`composer.json`): hanya `laravel/framework ^13.17`, `laravel/sanctum ^4.0`, `laravel/tinker ^3.0` (nol bloat pihak ketiga).
  - Frontend (`package.json`): `tailwindcss ^4`, `vite ^8`, `alpinejs ^3.17.5`.
  - Mobile (`mobile/pubspec.yaml`): `http ^1.2.2`, `shared_preferences ^2.3.2`.
- **Skala Codebase Saat Ini**: `28` migrations, `30` file Feature Test (`61/61` lulus, `1.272` assertions), `72+` dokumen teknis.

---

## 2. Daftar Technical Debt Terukur (Berdasarkan Dampak & Biaya Perbaikan)

| ID | Area Technical Debt | Bukti Aktual di Repository | Dampak | Biaya Perbaikan | Rencana Penanganan Aman |
|---|---|---|---|---|---|
| **TD-01** | **Service Class Berukuran Besar (> 700 baris)** | `ReportingService.php` (`951` baris), `InvoiceService.php` (`931` baris), `InventoryService.php` (`857` baris), `EstimateApprovalService.php` (`813` baris). | Sedang (memperlambat navigasi & review kode saat tim tumbuh). | Sedang (`4–6 hari`). | Pecah bertahap menjadi kelas fokus (mis. `InvoiceGatewayWebhookService`, `ExecutiveBiReportService`) hanya dengan 100% regression guard tanpa mengubah API contract. |
| **TD-02** | **Queue & Cache Masih Menggunakan Driver `database`** | `.env` / `config/queue.php` default `database`. | Sedang (berisiko *lock contention* di atas 50 bengkel aktif serentak). | Kecil (`1 hari` konfigurasi Redis di server staging/produksi). | Migrasi ke Redis saat tahap staging/produksi tanpa perubahan kode bisnis. |
| **TD-03** | **Repository Git Lokal Belum Memiliki Commit & Release Tag** | `git status -sb` menunjukkan `## No commits yet on master`. | Tinggi untuk tata kelola rilis & rollback. | Sangat Kecil (`15 menit`). | Lakukan initial commit bersih + branch protection + tag `v1.0.0-rc1` sebelum deploy staging. |
| **TD-04** | **Belum Ada Spesifikasi OpenAPI / Swagger Terautomasi** | Kontrak API saat ini terdokumentasi manual di Markdown. | Rendah–Sedang (penting bila Partner API dibuka). | Sedang (`2–3 hari`). | Hasilkan OpenAPI 3.1 spec saat Tahap D (Partner API) disetujui. |
| **TD-05** | **UI Web/Flutter Khusus Endpoint Phase 7 (`V2-12`–`V2-16`)** | Backend API + feature flags + automated test lengkap; UI visual khusus V2 belum dibuat agar tidak mengganggu UI P0 sebelum disetujui. | Rendah (fitur masih OFF default). | Sedang (`5–8 hari`). | Bangun UI Blade & Flutter secara bertahap hanya untuk fitur yang disetujui masuk pilot (`V2-13` & `V2-14` dulu). |
