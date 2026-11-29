# PHASE 5G — OPERATIONAL SUPPORT MANUAL
## Bengkel Management System (BMS SaaS)

---

## 1. Panduan Admin Platform (Super Admin)
- **Onboarding Tenant & Cabang**: Melalui `/platform/tenants`, buat tenant baru beserta paket langganan & akun Owner awal, lalu verifikasi status aktif, batas cabang, dan akses login Owner.
- **Pemantauan Harian**: Periksa `/platform/monitoring` setiap pagi untuk memastikan `backup.latest_status = success`, `failed_jobs = 0`, `outbox_dead_letter = 0`, dan `scheduler.age_minutes <= 5`.
- **Audit Log Platform**: Gunakan `/platform/audit-logs` untuk menelusuri perubahan langganan, suspensi tenant, dan error sistem.

## 2. Panduan Admin Bengkel (Owner / Manager Cabang)
- **Pengelolaan Cabang & Pengguna**: Atur cabang di `/branches`, staf & penugasan cabang di `/users`, peran di `/roles`, dan jenis kendaraan/checklist QC di `/vehicle-types`.
- **Operasional Harian**: Pantau alur `Booking & DP` → `Check-in` → `Work Order` → `Estimasi & Approval` → `Pekerjaan Mekanik` → `Stok` → `QC` → `Invoice & Kasir` → `Serah Terima` → `Garansi`.
- **Rekonsiliasi Stok & Invoice**: Jalankan `php artisan pilot:reconcile <tenant-slug>` secara berkala atau periksa selisih melalui Stock Opname (`/inventory`) dan Laporan Operasional (`/reports`).

---

## 3. Prosedur Penanganan Kasus Operasional

1. **Penanganan Keluhan & Investigasi Transaksi Bermasalah**:
   - Catat `X-Correlation-ID` (jika ada), nomor dokumen (`WO`, `EST`, `INV`, `PAY`, `DP`), tenant, dan cabang.
   - Telusuri jejak kronologis pada tab `Activity History` WO, `/audit-logs`, serta `/integrations` (untuk outbox/webhook).
2. **Prosedur Koreksi Data dengan Audit Trail**:
   - **Invoice**: Dilarang menghapus invoice terbit; gunakan fitur **Void & Terbitkan Ulang (Reissue)** dengan alasan wajib.
   - **Stok**: Dilarang mengubah saldo langsung di database; gunakan **Stock Opname** (dengan persetujuan Manager/Owner) atau **Retur WO / Retur Pembelian**.
   - **Pembayaran Lebih / Ganda**: Proses melalui fitur **Refund** ber-alasan wajib sehingga saldo invoice & laporan kas tetap seimbang.
3. **Penanganan Pembayaran Tertunda atau Gagal**:
   - Periksa status transaksi pada `/invoices/{id}` atau `/dp-payments` dan log webhook (`payment_webhook_logs`).
   - Jika pelanggan sudah membayar tunai lalu webhook online datang terlambat, refund kelebihan bayar dari kolom `overpayment_amount`.

---

## 4. Kategori Insiden & Alur Eskalasi

| Kategori | Dampak Operasional | Target Respon Awal | Alur Eskalasi |
|---|---|---|---|
| **SEV-1 (Kritis)** | Seluruh sistem down, DB gagal, kebocoran/error lintas tenant, atau kegagalan kasir massal. | **<= 15 menit** | Support L1 → DevOps/Backend On-Call + Tech Lead → Pemberitahuan Pemilik Produk & Owner Bengkel. |
| **SEV-2 (Tinggi)** | Modul utama terganggu di sebagian cabang, queue/backup gagal, atau webhook pembayaran macet. | **<= 1 jam** | Support L1 → Backend/QA Engineer → Aktifkan prosedur fallback manual (Runbook 1–7). |
| **SEV-3 (Sedang)** | Gangguan minor UI/ekspor, sinkronisasi outbox tertunda tanpa menghambat kasir/WO. | **<= 4 jam kerja** | Support L1 → Tim Engineering terjadwal pada jam kerja. |
| **SEV-4 (Rendah)** | Pertanyaan penggunaan, permintaan pelatihan, atau usulan perbaikan kosmetik. | **<= 1 hari kerja** | Support L1 / Admin Bengkel. |
