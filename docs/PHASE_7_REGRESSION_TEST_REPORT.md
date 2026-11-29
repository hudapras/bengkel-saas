# PHASE 7G — REGRESSION TEST REPORT (PHASE 1–7)
## Bengkel Management System (BMS SaaS)

**Tanggal Verifikasi**: `2026-11-29`  
**Hasil Keseluruhan**: **`PASS (100% — NOL REGRESI)`**

---

## 1. Ringkasan Eksekusi Otomatis

| Suite Pengujian | Hasil | Detail |
|---|---|---|
| **Laravel Full Automated Suite (`php artisan test --ansi`)** | **PASS** | **61 / 61 tests passed**, **1.272 assertions**, `0` failures, `0` errors (`134.9s`) |
| **Phase 7 — V2-12 & V2-13 (`Phase7StockForecastAndFleetAnalyticsTest`)** | **PASS** | Feature flag gating, zero auto-PO, holdout accuracy vs `min_stock`, stable `vehicles.id`, & incomplete downtime flagging |
| **Phase 7 — V2-14 & V2-16 (`Phase7AiAssistantAndSupplierIntegrationTest`)** | **PASS** | AI PII minimization, read-only advisory, mechanic feedback (`corrected` wajib alasan), cross-tenant 404, PO approval gate, idempotency, timeout safety, zero auto stock-in, & status mismatch reconciliation |
| **Flutter Static Analysis & Offline Sync Tests** | **PASS** | `flutter analyze`: `No issues found!`; `flutter test`: `4/4 passed` |
| **Frontend Production Build** | **PASS** | `vite build` bersih (`0` `<input type="number">` mentah) |

---

## 2. Status Akhir Resmi per Fitur Phase 7

| Kode | Fitur | Status Resmi | Catatan Kejujuran |
|---|---|---|---|
| **V2-12** | **Perkiraan Stok** | **`FEASIBILITY PASSED`** *(Engine & Holdout siap; `BLOCKED` produksi sampai histori pemakaian >= 30–90 hari)* | Default feature flag `v2_stock_forecast = false`; tidak membuat PO otomatis. |
| **V2-13** | **Analisis Armada** | **`READY FOR PILOT`** | Feature flag `v2_fleet_analytics` teruji; identitas stabil `vehicles.id`, downtime tidak dikarang saat timestamp tak lengkap. |
| **V2-14** | **Bantuan AI** | **`READY FOR PILOT`** *(Mode Sandbox)* / **`BLOCKED`** *(LLM Produksi sampai DPA & evaluasi live lulus)* | Label `SARAN AI`, nol mutasi otomatis, PII tersensor, feedback mekanik tercatat. |
| **V2-15** | **OBD/IoT & GPS** | **`BLOCKED`** | Ditunda; belum ada perangkat, vendor, persetujuan biaya, & persetujuan privasi GPS pemilik kendaraan. |
| **V2-16** | **Pemesanan ke Pemasok** | **`FEASIBILITY PASSED`** *(Adapter Sandbox & Kontrak siap; `BLOCKED` produksi sampai pemasok live siap)* | PO wajib disetujui, idempoten, kegagalan tak hapus PO lokal, stok hanya bertambah via GRN. |
