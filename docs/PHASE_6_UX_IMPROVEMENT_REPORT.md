# PHASE 6D — USER EXPERIENCE & WORKFLOW IMPROVEMENT REPORT
## Bengkel Management System (BMS SaaS)

---

## 1. Peningkatan UX yang Telah Diimplementasikan

1. **Pencarian Cepat Terpadu Pelanggan & Kendaraan (`GET /api/v1/quick-lookup?q=...`)**:
   - Menggabungkan pencarian nama/telepon/kode pelanggan dan plat nomor/VIN/merek kendaraan dalam **satu request ringan** ber-isolasi tenant (`limit 10` per entitas), mengurangi langkah input saat membuka Booking atau Work Order walk-in.
2. **Standarisasi Input Angka & Nominal Indonesia (`<x-ui.number-input>`) + Tema Apple iOS Liquid Glass**:
   - `0` kemunculan `<input type="number">` mentah di seluruh Blade; seluruh nominal Rupiah & kuantitas memakai pemisah ribuan titik dan pratinjau magnitudo untuk mencegah kesalahan kelebihan angka nol.
3. **Alur Mobile Flutter Sesuai Peran**:
   - Mekanik melihat banner `REWORK QC` saat hasil QC gagal & menyimpan log offline secara idempoten saat koneksi lemah.
   - Pelanggan / PIC Armada melihat divisi kendaraan, status Multi-Tier Approval, Garansi Servis + tombol `Klaim`, serta tombol `Bayar Online` pada Invoice.

---

## 2. Backlog Prioritas Peningkatan UX Berikutnya (Menunggu UAT Perwakilan Pengguna)

| Prioritas | Usulan Perbaikan | Dampak | Risiko | Prasyarat UAT |
|---|---|---|---|---|
| **P1** | Scan QR/Barcode nomor WO & SKU sparepart di Web & Flutter | Mempercepat pengambilan part gudang & cek status WO | Rendah | Uji coba langsung bersama kepala gudang & mekanik bengkel |
| **P1** | Sticky bottom action bar di layar kecil (tablet/HP) untuk kasir & SA | Mengurangi scroll saat check-in di bay servis | Rendah | Uji perangkat layar <= 390px bersama Service Advisor |
| **P2** | Kompresi gambar otomatis di sisi klien Flutter sebelum upload foto check-in/QC | Menghemat kuota & mempercepat upload di area sinyal lemah | Sedang | Uji kualitas keterbacaan foto kerusakan bodi |
