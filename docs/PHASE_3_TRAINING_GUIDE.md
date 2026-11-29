# Panduan Pelatihan Pengguna Berdasarkan Peran — PHASE 3 (`PHASE_3_TRAINING_GUIDE.md`)

Panduan ini disusun dalam Bahasa Indonesia sesuai fitur aktual yang tersedia dan teruji pada aplikasi Web (bertema **iOS Liquid Glass** dengan input angka standar Indonesia berpemisah titik ribuan otomatis) dan aplikasi Mobile **Flutter** (`mobile/`).

> [!NOTE]
> **Catatan Pengambilan Tangkapan Layar Aktual (Visual Capture)**: Sesuai aturan integritas dokumentasi Phase 3, panduan ini **tidak menyertakan gambar rekayasa/mock**. Pengambilan tangkapan layar otomatis membutuhkan Google Chrome dengan fitur *Remote Debugging* aktif (`chrome://inspect/#remote-debugging`) pada mesin lokal saat server `php artisan serve` berjalan. Seluruh rute antarmuka pada 6 peran di bawah ini telah diverifikasi secara otomatis melalui HTTP feature tests.

---

## 1. Pemilik Bengkel (Owner) & Manajer Cabang

1. **Dashboard & Perpindahan Cabang**: Masuk ke `/dashboard`, gunakan pemilih **Cabang** di kanan atas untuk berpindah pantauan antar cabang (khusus Owner; Manajer otomatis terkunci pada cabangnya).
2. **Pengaturan Cabang & Pengguna**: Buka menu **Cabang** (`/branches`) untuk mengatur kapasitas slot booking per jam, lalu menu **Pengguna** (`/users`) untuk mengirim tautan undangan staf baru beserta hak akses cabangnya.
3. **Katalog Jasa & Kebijakan DP**: Buka **Jenis Kendaraan** (`/vehicle-types`) untuk mengatur tarif jasa standar & checklist inspeksi, serta **DP & Verifikasi Bayar** (`/dp-payments`) untuk mengatur mode DP (`Tanpa DP`, `Opsional`, `Wajib`). Input nominal otomatis memformat titik ribuan (`150.000`) dan menampilkan lencana besaran (`150 rb`) agar tidak kelebihan angka nol.
4. **Persetujuan Khusus Manajer/Owner**:
   - Setujui selisih perhitungan fisik gudang pada menu **Suku Cadang & Stok** (`/inventory`).
   - Setujui permohonan **Pembayaran Tempo (Kredit)** pada halaman detail **Invoice & Kasir** (`/invoices/{id}`).
5. **Laporan, Monitoring & Audit**: Buka **Laporan Operasional** (`/reports`) untuk memantau 7 laporan P0 & mengekspor CSV, **Monitoring Integrasi** (`/integrations`) untuk memantau antrean outbox/webhook, serta **Audit Log** (`/audit-logs`) untuk menelusuri rekam jejak sensitif.

---

## 2. Service Advisor (SA)

1. **Booking & Walk-in**: Buka menu **Booking** (`/bookings`) untuk menjadwalkan kedatangan sesuai sisa kuota jam cabang atau mendaftarkan pelanggan/kendaraan baru secara *walk-in*.
2. **Check-in & Foto 7 Sudut**: Buka **Check-in Kendaraan** (`/checkins`), isi odometer masuk, tingkat BBM, keluhan pelanggan, checklist kondisi fisik awal, dan unggah foto kendaraan; sistem otomatis menerbitkan **Work Order**.
3. **Pusat Kendali Work Order 12 Tab** (`/work-orders/{id}`):
   - Tambahkan jasa/suku cadang di tab **Pekerjaan** atau **Sparepart**, lalu terbitkan **Estimasi (`V1`)** di tab **Estimasi**.
   - Di tab **Approval**, buat **Tautan Persetujuan OTP** atau catat persetujuan manual (disertai bukti catatan wajib), lalu kirim pesan sekali klik di menu **Notifikasi & WA** (`/notifications`).
   - Tugaskan mekanik di tab **Mekanik**. Bila mekanik mengajukan temuan tambahan, klik **Konversi ke Revisi Estimasi (`V2`)** dan tunggu persetujuan pelanggan sebelum melanjutkan pengerjaan.
   - Setelah mekanik selesai, ubah status WO ke **QC**, isi checklist pemeriksaan & uji jalan di tab **QC**, lalu catat **Serah Terima Kendaraan** setelah tagihan lunas/tempo disetujui.

---

## 3. Mekanik (Web & Aplikasi Mobile Flutter Offline-First)

1. **Melihat Tugas**: Masuk ke `/mechanic-tasks` di Web atau buka aplikasi **Bengkel Management Mobile** (`Tugas Mekanik`) yang hanya menampilkan Work Order yang ditugaskan kepada Anda.
2. **Mulai, Jeda & Selesai Kerja**: Ketuk tombol **Mulai**, **Jeda**, atau **Selesai** untuk merekam waktu pengerjaan aktual.
3. **Checklist, Foto & Temuan Tambahan**: Ketuk **Checklist & Temuan** untuk mengisi checklist teknis, melampirkan foto bukti, dan mengajukan permintaan suku cadang/pekerjaan tambahan (input harga/qty otomatis terformat ribuan Indonesia).
4. **Mode Koneksi Lemah / Offline di Area Pit**: Saat sinyal terputus, seluruh catatan dan checklist tersimpan aman pada **Draft Lokal** perangkat. Begitu koneksi kembali stabil, ketuk tombol **Sinkronkan** di bagian atas layar untuk mengirim seluruh antrean secara otomatis tanpa duplikasi.

---

## 4. Petugas Gudang (Warehouse)

1. **Master Suku Cadang & Pembelian (`PO & GRN`)**:
   - Kelola kategori & SKU pada menu **Suku Cadang & Stok** (`/inventory`).
   - Daftarkan pemasok dan buat pesanan di menu **Pembelian (PO & GRN)** (`/purchasing`), lalu konfirmasi **Penerimaan Barang (GRN)** penuh atau bertahap saat barang tiba untuk menambah stok cabang & memperbarui HPP rata-rata.
2. **Reservasi, Pengeluaran & Retur WO**: Buka tab **Sparepart** pada Work Order untuk mengeluarkan barang yang telah tereservasi (**Pakai**) atau menerima kembali barang lebih (**Retur**).
3. **Transfer Antar Cabang & Stock Opname**: Di menu **Suku Cadang & Stok** (`/inventory`), kirim barang mutasi antar cabang (barang berstatus *In-Transit* hingga dikonfirmasi cabang tujuan) dan ajukan perhitungan fisik **Stock Opname** untuk disetujui Manajer/Owner.

---

## 5. Kasir

1. **Verifikasi Bukti Transfer DP**: Buka **DP & Verifikasi Bayar** (`/dp-payments`), periksa lampiran bukti transfer pelanggan (`Buka Bukti`), lalu klik **Terima** atau **Tolak** (pengembalian dana DP yang dibatalkan dapat diproses melalui halaman detail Booking `/bookings/{id}` atau endpoint refund DP oleh Kasir/Manajer).
2. **Penerbitan Invoice & Alokasi DP Otomatis**: Pada tab **Invoice** Work Order atau menu **Invoice & Kasir** (`/invoices`), terbitkan Invoice resmi; uang muka (DP) booking otomatis memotong tagihan akhir.
3. **Pembayaran Bertahap, Pelunasan, Refund & Cetak Struk**: Catat pembayaran (`Tunai`, `Transfer`, `QRIS`, `EDC`), proses refund apabila terjadi kelebihan bayar, atau gunakan tombol **Cetak A4** dan **Struk Termal (80mm)** untuk diserahkan ke pelanggan. Jika terdapat kekeliruan item pada invoice terbit, gunakan fitur **Void & Terbitkan Ulang** disertai alasan wajib.

---

## 6. Pelanggan & PIC Perusahaan Armada (Portal Web & Mobile Flutter)

1. **Booking Mandiri & Pantauan DP**:
   - **Portal Web**: Masuk ke `/dashboard` (`Portal Pelanggan` / `Portal Armada Perusahaan`), klik **+ Buat Booking Servis** atau menu **Booking** (`/bookings`) untuk mengajukan jadwal servis dan mengunggah bukti transfer DP, serta menu **DP & Verifikasi Bayar** (`/dp-payments`) untuk memantau status verifikasi DP Anda.
   - **Aplikasi Mobile Flutter**: Buka **Portal Pelanggan / Portal PIC Armada**, pilih tab navigasi bawah **Booking & DP**, lalu ketuk tombol **Booking Baru** untuk mengajukan jadwal servis dan memantau status DP.
2. **Menyetujui atau Menolak Estimasi**: Buka tab **Estimasi & Tagihan** (atau buka tautan WhatsApp berpengaman kode **OTP 6 digit** dari Service Advisor), tinjau rincian biaya `V1`/`V2`, lalu ketuk **Setujui Estimasi** atau **Tolak** sesuai wewenang/limit PIC Armada.
3. **Pantau Status Servis & Tagihan**: Pantau progres pengerjaan kendaraan secara real-time dari Check-in hingga **Siap Diambil**, serta periksa rincian Invoice dan sisa tagihan pada akun Anda.
