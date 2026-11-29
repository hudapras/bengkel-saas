# PHASE 7B — STOCK FORECAST FEASIBILITY & ACCURACY REPORT (V2-12)
## Bengkel Management System (BMS SaaS)

**Status Fitur**: **`BLOCKED (PRODUCTION — DATA HISTORIS PRODUKSI = 0)`** | **`FEASIBLE FOR ENGINE & HOLDOUT VALIDATION (FEATURE-FLAGGED OFF)`**

---

## 1. Evaluasi Kelayakan Data

- **Sumber Data Valid**: `stock_movements` (`movement_type = 'wo_consume'` dikurangi `'wo_return'`), `branch_inventories` (`qty_on_hand`, `qty_reserved`, `min_stock`), dan `purchase_order_items` (stok sedang dalam perjalanan / *in-transit* dari PO `ordered`/`partially_received`).
- **Kondisi Data Saat Ini**: Pada database `bengkel_saas` pra-produksi, jumlah mutasi `wo_consume` aktual adalah **`0`**. Sesuai Aturan Wajib #7 (*"Jangan membuat data historis palsu untuk memenuhi kebutuhan model atau analitik"*), sistem tidak boleh memproduksi prediksi produksi dari data fiktif.
- **Batas Minimum Data Produksi**: Rekomendasi statistik baru memiliki tingkat kepercayaan memadai (`medium`/`high`) apabila sebuah cabang memiliki minimal **30–90 hari** histori pemakaian suku cadang aktual. Di bawah itu, tingkat kepercayaan wajib ditandai `low (data belum cukup)` dan jatuh kembali ke referensi `min_stock`.

---

## 2. Rancangan Metode & Rencana Uji Akurasi Holdout

1. **Formula Transparan (Tanpa Black-Box)**:
   - `daily_usage_rate = net_consumed_qty_in_window / window_days`
   - `projected_demand = ceil(daily_usage_rate * (lead_time_days + review_period_days) * safety_factor)`
   - `recommended_order_qty = max(0, projected_demand - (qty_available + qty_in_transit))`
   - Setiap rekomendasi menyertakan **penjelasan teks dasar perhitungan**, rentang tanggal data sumber, dan tingkat kepercayaan (`low` / `medium` / `high`).
2. **Kontrol Pengguna**: Pengguna memutuskan secara manual apakah rekomendasi akan dijadikan Draft PO; sistem **tidak pernah** membuat PO otomatis tanpa persetujuan.
3. **Metodologi Uji Kelayakan (Holdout Backtest)**:
   - Memisahkan periode historis menjadi *training window* (mis. 60 hari pertama) dan *holdout evaluation window* (30 hari berikutnya yang tidak dipakai membangun model).
   - Membandingkan MAE (*Mean Absolute Error*), insiden *stockout*, dan *overstock* antara metode peramalan vs aturan `min_stock` statis.
   - **Prinsip Kejujuran**: Tidak mengklaim rekomendasi lebih akurat dari `min_stock` apabila hasil holdout tidak membuktikannya secara objektif.
