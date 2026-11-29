# Arsitektur PHASE 2 — Operational MVP

Dokumen ini mendefinisikan perluasan arsitektur dari fondasi Phase 1 menuju **Phase 2 (Operational MVP)**, dengan fokus eksekusi bertahap dimulai dari **PHASE 2A (Booking, Konfigurasi & Pembayaran DP Manual, Vehicle Check-in & Inspeksi, serta Work Order Core)**.

---

## 1. Prinsip Inti Arsitektur Operasional

1. **Work Order sebagai Pusat Gravitasi Transaksi**:
   - Seluruh aktivitas operasional bermuara dan berelasi ke `work_orders` (`booking_id` 1:1 opsional, `vehicle_checkin_id` 1:1, dan siap ditautkan ke `estimates`, `mechanic_assignments`, `stock_reservations`, `quality_controls`, serta `invoices` pada subfase 2B–2E).
2. **Isolasi Multi-Tenant & Multi-Branch yang Presisi Sesuai Peran**:
   - **Owner Bengkel**: Mengakses seluruh cabang dalam tenant miliknya, dengan pemilih cabang aktif untuk pencatatan transaksi.
   - **Staf Operasional (`Manager`, `Service Advisor`, `Mekanik`, `Petugas Gudang`, `Kasir`)**: Dibatasi ketat pada daftar cabang yang ditugaskan (`branch_user`) melalui `BranchScope` dan Policy.
   - **Pelanggan & Fleet Manager**: Dapat melakukan booking dan memantau status servis kendaraannya sendiri lintas cabang aktif dalam tenant yang sama, namun dibatasi ketat pada kepemilikan `customer_id` / `fleet_company_id`.
3. **Snapshot Immutability pada Transaksi**:
   - Harga layanan (`booking_services.unit_price_snapshot`, `work_order_items.unit_price`), persentase pajak, kebijakan DP (`bookings.dp_mode_snapshot`), serta daftar item checklist inspeksi (`checkin_inspection_items.item_name`) disimpan sebagai **snapshot** pada saat transaksi dibuat. Perubahan data master di masa depan tidak pernah merusak catatan historis.
4. **Kontrol Konkurensi & Idempotensi**:
   - Pemesanan slot jadwal dikunci di level baris database (`SELECT ... FOR UPDATE` pada `booking_slots`) untuk mencegah *double booking* melebihi kapasitas jam cabang.
   - Penomoran dokumen (`BK`, `CI`, `WO`, `PAY`) menggunakan penghitung atomik terkunci pada `document_sequences`.
   - Pencatatan pembayaran DP menyertakan `idempotency_key` unik untuk mencegah pencatatan pembayaran ganda.

---

## 2. Pembagian Subfase Eksekusi Phase 2

| Subfase | Cakupan Modul | Status |
| :--- | :--- | :--- |
| **PHASE 2A** | Validasi Phase 1, Booking & Slot Locking, Pengaturan DP & Pembayaran DP Manual (Tunai & Verifikasi Transfer), Check-in & Inspeksi Snapshot + Foto + Odometer, Work Order Core & State Machine | **Aktif / Selesai di Subfase Ini** |
| **PHASE 2B** | Estimasi Ber-versi (`V1, V2...`), Multi-Channel Approval (Portal, Link OTP Aman, Lisan SA, PIC Fleet), Penugasan & Log Kerja Mekanik | Menunggu Persetujuan setelah 2A |
| **PHASE 2C** | Master Suku Cadang, Inventori per Cabang, Reservasi, Konsumsi WO, Stock Opname, Transfer Stok Antar Cabang | Terjadwal |
| **PHASE 2D** | Invoice dari WO, Pembayaran Tunai/Transfer/Sebagian/Tempo Manager, Alokasi DP ke Invoice, Refund, Cetak Invoice & Struk | Terjadwal |
| **PHASE 2E** | Quality Control Gate, Notifikasi In-App/Email & WhatsApp Manual, Laporan Operasional P0, Fleet Management | Terjadwal |
| **PHASE 2F** | Aplikasi Mobile Flutter (Mekanik dengan Offline Draft Queue + Pelanggan & Fleet) | Terjadwal |
| **PHASE 2G** | Sinkronisasi Riwayat Servis ke Aplikasi Kendaraan (Outbox + Queue Retry), Payment Gateway Sandbox + Webhook HMAC, Audit Akhir | Terjadwal |
