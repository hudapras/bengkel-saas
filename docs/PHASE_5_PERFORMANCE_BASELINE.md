# PHASE 5E — PERFORMANCE & CAPACITY BASELINE
## Bengkel Management System (BMS SaaS)

---

## 1. Optimasi Indeks Database yang Diterapkan

Migration [2026_11_29_130001_add_phase5_operational_observability_and_indexes.php](file:///c:/laragon/www/bengkl-new/database/migrations/2026_11_29_130001_add_phase5_operational_observability_and_indexes.php) menambahkan indeks komposit terukur pada jalur query terpadat tanpa mengubah data maupun skema relasional:

- `customers`: `idx_p5_customers_tenant_name (tenant_id, name)` & `idx_p5_customers_tenant_phone (tenant_id, phone)`
- `vehicles`: `idx_p5_vehicles_tenant_plate (tenant_id, plate_number)`
- `work_orders`: `idx_p5_wo_tenant_branch_status_dt (tenant_id, branch_id, status, created_at)`
- `invoices`: `idx_p5_inv_tenant_branch_status_dt (tenant_id, branch_id, status, issued_at)`
- `stock_movements`: `idx_p5_sm_tenant_branch_part_dt (tenant_id, branch_id, sparepart_id, created_at)`

---

## 2. Kondisi & Hasil Pengukuran Baseline (Terverifikasi Otomatis)

- **Lingkungan Uji**: PHP `8.5.11`, Laravel `13.44.1`, MySQL `8.0.30`, dataset seed multi-tenant (`2` tenant, `3` cabang, pengguna multi-role, pelanggan, kendaraan, WO, estimasi, invoice, dan mutasi stok).
- **Target PRD**: **95% pencarian & pembukaan halaman selesai <= 2.000 ms (2 detik)** | **Ketersediaan >= 99,5% per bulan**.
- **Hasil Pengujian Otomatis (`Phase5ReliabilityObservabilityAndPerformanceTest::test_phase5e_performance_baseline_key_endpoints_meet_2_second_prd_target`)**:
  - Pencarian pelanggan (`/api/v1/customers?q=Budi`): **< 2.000 ms (PASS)**
  - Pencarian kendaraan (`/api/v1/vehicles?q=B`): **< 2.000 ms (PASS)**
  - Daftar Work Order, Estimasi, Invoice, & Mutasi Stok: **< 2.000 ms (PASS)**
  - Laporan Operasional & Nilai Stok (`/api/v1/reports/summary`, `/api/v1/reports/stock-valuation`): **< 2.000 ms (PASS)**
  - Ekspor native Excel (`.xlsx`) & PDF (`.pdf`): **< 2.000 ms (PASS)**
  - Halaman Admin Platform (`/platform/monitoring`): **< 2.000 ms (PASS)**

> **Catatan Kapasitas**: Baseline ini diukur pada beban tunggal di lingkungan pengembangan/CI lokal. Sebelum go-live skala tinggi (>50 bengkel aktif serentak), jalankan load test HTTP konkuren (mis. k6/JMeter) di server staging yang setara spesifikasi produksi dan aktifkan Redis untuk cache/queue driver serta opcache PHP.
