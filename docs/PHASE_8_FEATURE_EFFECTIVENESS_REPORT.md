# PHASE 8B — PHASE 7 FEATURE EFFECTIVENESS REPORT
## Bengkel Management System (BMS SaaS)

---

## Evaluasi & Rencana Optimasi per Fitur Phase 7 (Pasca Data Pilot Terkumpul)

| Fitur Phase 7 | Status Saat Ini | Metrik Evaluasi Pasca-Pilot | Arah Optimasi yang Disarankan | Batasan Wajib |
|---|---|---|---|---|
| **V2-12 Perkiraan Stok** | `FEASIBILITY PASSED` (OFF default) | MAE holdout per kategori & cabang vs `min_stock`, rasio stockout & overstock. | Tambahkan filter per kategori suku cadang & deteksi lonjakan musiman setelah >= 90 hari data nyata. | Tetap bantuan keputusan; **tidak** membuat PO otomatis. |
| **V2-13 Analisis Armada** | `READY FOR PILOT` | Persentase WO dengan `entered_at` & `completed_at` lengkap (`data_incomplete` rate). | Tambahkan perbandingan antarperiode (MoM/QoQ) biaya & downtime pada unit dengan data valid. | Jangan menyimpulkan akar penyebab downtime tanpa data pendukung. |
| **V2-14 Bantuan AI** | `READY FOR PILOT` (Sandbox) | Rasio feedback mekanik (`accepted` vs `corrected` vs `rejected`) di `ai_assistant_suggestions`. | Perbaiki prompt/aturan berdasarkan catatan `corrected` mekanik; tetap kirim hanya data teknis bebas PII. | Mekanik tetap pengambil keputusan; nol mutasi transaksi otomatis. |
| **V2-15 OBD/IoT & GPS** | `BLOCKED` (Ditunda) | Stabilitas pembacaan, biaya per unit/bulan, & tingkat persetujuan GPS. | Tetap dibekukan hingga studi vendor & persetujuan biaya/privasi lulus. | Hentikan/tolak bila rasio manfaat terhadap biaya tidak masuk akal. |
| **V2-16 Integrasi Pemasok** | `FEASIBILITY PASSED` (Sandbox) | Tingkat sukses sync PO, jumlah `mismatch` rekonsiliasi, ketepatan konversi satuan. | Stabilkan integrasi dengan 1 pemasok pilot terlebih dahulu sebelum menambah pemasok kedua. | Stok hanya bertambah via GRN sah, bukan dari status PO pemasok. |
