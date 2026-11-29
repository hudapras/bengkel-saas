# Rencana Pelaksanaan Pilot Operasional — PHASE 3 (`PHASE_3_PILOT_PLAN.md`)

## 1. Tujuan & Prinsip Pilot

Pelaksanaan **Phase 3 — Pilot** bertujuan memvalidasi kesiapan operasional harian **Bengkel Management System** pada **1 Tenant Bengkel** dengan **2 Cabang** menggunakan data yang bersih, dapat ditelusuri (*traceable*), dan sepenuhnya terisolasi tanpa mencampur transaksi atau mengganggu operasional lama sebelum dinyatakan lulus rekonsiliasi.

---

## 2. Topologi Tenant & Dua Cabang Pilot

| Entitas | Peran dalam Pilot | Konfigurasi & Karakteristik |
| :--- | :--- | :--- |
| **Tenant Pilot** | Satu bengkel induk | Pengaturan pajak PPN, kebijakan DP, master kategori & katalog suku cadang dikelola terpusat di level tenant. |
| **Cabang A (Utama)** | Cabang Operasional Utama | Menjalankan alur penuh harian: Booking, DP, Check-in, WO, Estimasi, Mekanik, Gudang, PO/GRN, QC, Invoice, Kasir, & Serah Terima. |
| **Cabang B (Kedua / Uji)** | Cabang Kedua & Mitra Mutasi | Menguji isolasi akses staf antar cabang, penomoran dokumen independen (`BK-BRB-...`, `WO-BRB-...`, `INV-BRB-...`), pengiriman/penerimaan transfer stok 2 tahap, serta filter laporan gabungan vs per cabang bagi Owner. |

---

## 3. Matriks Pengguna & Hak Akses Pilot

| Peran Pengguna | Penugasan Cabang | Wewenang Utama yang Diuji |
| :--- | :---: | :--- |
| **Owner Bengkel** | Semua Cabang (`A` & `B`) | Konfigurasi bengkel, persetujuan kredit tempo/opname, pantauan laporan per cabang & gabungan, serta audit log. |
| **Manager Cabang A** | Khusus Cabang `A` | Supervisi operasional Cabang A, persetujuan Stock Opname & kredit tempo Cabang A (ditolak mengakses Cabang B). |
| **Service Advisor (SA)** | Khusus Cabang `A` / `B` | Booking, walk-in, check-in & foto 7 sudut, pembuatan WO, estimasi `V1/V2`, kirim link OTP, QC, serah terima, & WA manual. |
| **Mekanik** | Khusus Cabang `A` | Akses Web & Aplikasi Flutter Mekanik hanya pada WO yang ditugaskan, checklist, foto temuan, & sinkronisasi draft offline. |
| **Petugas Gudang** | Khusus Cabang `A` / `B` | Master suku cadang, PO & penerimaan GRN, pengeluaran/retur suku cadang WO, transfer antar cabang, & hitung fisik opname. |
| **Kasir** | Khusus Cabang `A` | Verifikasi bukti transfer DP, penerbitan Invoice, alokasi DP, pelunasan kasir, refund kelebihan bayar, & cetak struk. |
| **Pelanggan & PIC Armada** | Portal Lintas Cabang Tenant | Booking mandiri, pantau status WO, setujui/tolak estimasi sesuai batas otorisasi PIC, & lihat tagihan unit miliknya. |

---

## 4. Tahapan & Jadwal Eksekusi Pilot (14 Hari Kerja)

1. **Hari 1–2 (Persiapan & Dry-Run Migrasi)**: Pembersihan berkas CSV master (Pelanggan, Kendaraan, Suku Cadang, Pemasok, Saldo Awal Stok), eksekusi `pilot:migrate --dry-run`, perbaikan baris gagal, dan persetujuan tertulis pemilik data.
2. **Hari 3 (Cutover Data Master & Opening Balance + Pelatihan)**: Backup database, eksekusi `pilot:migrate --commit`, verifikasi Stock Opname awal per cabang, dan sesi pelatihan 6 peran pengguna.
3. **Hari 4–5 (UAT Terpandu 5 Skenario A–E)**: Simulasi terawasi di Cabang Uji (Cabang B) dan Cabang Utama (Cabang A).
4. **Hari 6–12 (Operasional Pilot Harian Paralel)**: Penggunaan nyata transaksi harian disertai pemantauan halaman `/integrations` dan rekonsiliasi harian (`php artisan pilot:reconcile`).
5. **Hari 13–14 (Rekonsiliasi Akhir & Sign-off)**: Pencocokan stok fisik gudang vs saldo sistem, pencocokan kas/bank/DP/piutang vs laporan invoice, dan penandatanganan `PHASE_3_PILOT_SIGNOFF.md`.
