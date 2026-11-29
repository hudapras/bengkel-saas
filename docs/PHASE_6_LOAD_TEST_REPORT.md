# PHASE 6B — LOAD TEST REPORT
## Bengkel Management System (BMS SaaS)

---

## 1. Skenario & Metodologi Load Test Terulang

- **Suite Uji**: [Phase6ScaleMaturityBiAndLoadTest.php](file:///c:/laragon/www/bengkl-new/tests/Feature/Phase6/Phase6ScaleMaturityBiAndLoadTest.php) (`test_phase6b_repeatable_burst_load_test_meets_prd_p95_under_2_seconds`).
- **Profil Beban**: 40 permintaan burst beruntun (8 putaran × 5 endpoint terpadat: `/api/v1/health`, `/api/v1/quick-lookup?q=B`, `/api/v1/work-orders`, `/api/v1/invoices`, `/api/v1/reports/executive-bi`) di atas stack PHP `8.5.11` + Laravel `13.44.1` + MySQL `8.0.30`.
- **Target PRD**: **P95 <= 2.000 ms (2 detik)** dengan **0% error rate**.

---

## 2. Hasil Pengukuran & Batas Kapasitas

- **Total Request**: `40` request burst.
- **Error Rate (HTTP 5xx / 4xx tak terduga)**: **`0%`** (`40/40 HTTP 200 OK`).
- **P95 Latency**: Terverifikasi otomatis **`< 2.000 ms`** (memenuhi target PRD).
- **Batasan Pengujian Lokal**: Pengujian ini dijalankan pada single-node lokal tanpa beban konkuren multi-proses jaringan. Sebelum peluncuran skala > 50 bengkel aktif bersamaan, jalankan uji beban konkuren eksternal (`k6` / `Locust`, 100–300 VU selama 15 menit) pada lingkungan Staging yang menggunakan Nginx + PHP-FPM + Redis.
