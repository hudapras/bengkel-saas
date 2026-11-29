# PHASE 7 — DOKUMENTASI PENGGUNA & ADMINISTRATOR
## Bengkel Management System (BMS SaaS)

---

## 1. Panduan Administrator Platform (Aktivasi Feature Flag per Tenant)
Aktifkan atau nonaktifkan fitur Phase 7 secara terpisah per tenant melalui `PUT /api/v1/platform/feature-flags`:
- `v2_stock_forecast`: Aktifkan hanya untuk bengkel yang telah memiliki >= 30–90 hari histori mutasi `wo_consume`.
- `v2_fleet_analytics`: Aktifkan untuk bengkel yang melayani pelanggan armada korporasi.
- `v2_ai_assistant`: Aktifkan pada mode Sandbox untuk uji coba mekanik/SA; **jangan** aktifkan ke provider LLM publik sebelum DPA privasi disetujui.
- `v2_supplier_integration`: Aktifkan hanya setelah pemasok menyepakati spesifikasi API & mapping SKU.

## 2. Panduan Pengguna Bengkel
1. **Perkiraan Stok (`V2-12`)**: Buka rekomendasi per cabang, baca tingkat kepercayaan (`low`/`medium`/`high`) dan dasar perhitungannya, lalu buat PO secara manual bila disetujui (sistem tidak membuat PO otomatis).
2. **Analisis Armada (`V2-13`)**: Filter berdasarkan periode, divisi, atau cabang; perhatikan indikator `data_incomplete` bila ada WO yang belum memiliki waktu selesai sah.
3. **Bantuan AI (`V2-14`)**: Gunakan ringkasan keluhan & saran pemeriksaan awal sebagai **referensi awal**; mekanik wajib memeriksa fisik kendaraan dan mencatat feedback `accepted`, `rejected`, atau `corrected` (dengan catatan koreksi).
4. **Integrasi Pemasok (`V2-16`)**: Petakan SKU pemasok terlebih dahulu, pastikan PO sudah disetujui (`approved`), kirim sinkronisasi, dan lakukan rekonsiliasi status. Stok gudang tetap hanya bertambah melalui penerimaan barang (GRN) yang sah.
