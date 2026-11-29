# PHASE 7 — RELEASE & ROLLBACK PLAN
## Bengkel Management System (BMS SaaS)

---

## 1. Strategi Rilis Aman Berbasis Feature Flag (Zero-Risk Rollout)
1. Seluruh fitur Phase 7 dirilis dalam keadaan **OFF secara default** (`tenant_feature_flags`) sehingga rilis kode tidak mengubah perilaku operasional bengkel eksisting.
2. Urutan aktivasi bertahap:
   - **Gelombang 1 (Staging/Pilot)**: Aktifkan `v2_fleet_analytics` pada 1 tenant armada uji.
   - **Gelombang 2 (Setelah >= 60 Hari Data Nyata)**: Evaluasi `GET /api/v1/v2/stock-forecast/accuracy`; aktifkan `v2_stock_forecast` hanya jika akurasi holdout memadai.
   - **Gelombang 3 (Sandbox UAT Mekanik)**: Uji `v2_ai_assistant` pada 1 cabang dan kumpulkan rasio feedback `accepted`/`corrected`/`rejected`.
   - **Ditunda (`BLOCKED`)**: `v2_obd_iot` (V2-15) & koneksi live `v2_supplier_integration` (V2-16) hingga vendor & persetujuan siap.

## 2. Prosedur Rollback Instan (Tanpa Downtime)
1. **Kill-Switch Feature Flag (< 5 detik)**: Set `is_enabled = false` pada `PUT /api/v1/platform/feature-flags` untuk segera menonaktifkan fitur tanpa redeploy atau rollback database.
2. **Rollback Skema (Hanya bila diperlukan saat maintenance)**: Migration `2026_11_29_150001_create_phase7_ai_and_supplier_integration_tables` bersifat aditif murni (3 tabel baru tanpa mengubah tabel Phase 1–6), sehingga aman di-rollback bila belum ada data produksi.
