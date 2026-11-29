# Rencana Rollback & Penanganan Insiden Operasional — PHASE 3 (`PHASE_3_ROLLBACK_PLAN.md`)

> [!CAUTION]
> **Aturan Mutlak Integritas Audit**: Dalam kondisi gangguan atau perbaikan insiden apa pun, **dilarang menghapus bukti transaksi (`invoices`, `payments`, `stock_movements`) maupun rekam jejak `audit_logs`**. Seluruh koreksi wajib menggunakan mekanisme resmi (*Void & Reissue*, *Refund*, atau *Stock Opname*).

---

## 1. Menghentikan Sementara Operasional Sistem (Maintenance Mode)

Apabila ditemukan insiden kritis pada saat pilot berlangsung:
```powershell
php artisan down --secret="bms-pilot-emergency-access"
```
Tim teknis tetap dapat mengakses aplikasi melalui `/bms-pilot-emergency-access` untuk verifikasi rekonsiliasi sebelum membuka kembali akses dengan `php artisan up`.

---

## 2. Backup & Restore Database serta Berkas Privat

### Backup Terjadwal & Pra-Cutover
```powershell
# 1. Backup arsip aplikasi terverifikasi SHA-256 (baris tabel + berkas privat tenant):
php artisan pilot:backup --tenant=bengkel-maju-jaya-demo

# 2. Backup level engine MySQL penuh (opsional untuk DR server penuh):
mysqldump --single-transaction --routines --triggers -u root bengkel_saas > backup_bengkel_saas_YYYYMMDD_HHMM.sql
Compress-Archive -Path storage/app/private/tenants -DestinationPath backup_tenant_files_YYYYMMDD_HHMM.zip
```

### Restore Saat Bencana (Disaster Recovery)
1. Aktifkan `php artisan down --secret="bms-pilot-emergency-access"`.
2. Verifikasi integritas checksum arsip terlebih dahulu tanpa mengubah database:
   ```powershell
   php artisan pilot:restore backups/pilot-backup-bengkel-maju-jaya-demo-YYYYMMDD_HHMMSS.json --verify-only
   ```
3. Jalankan pemulihan atomik (tabel bisnis + berkas privat tenant) atau pulihkan dump SQL penuh:
   ```powershell
   php artisan pilot:restore backups/pilot-backup-bengkel-maju-jaya-demo-YYYYMMDD_HHMMSS.json --force
   ```
4. Jalankan `php artisan config:clear && php artisan cache:clear`.
5. Jalankan `php artisan pilot:reconcile {tenant_slug}` untuk memastikan konsistensi pasca-restore sebelum `php artisan up`.

---

## 3. Menangani Migrasi Data yang Gagal

- Seluruh eksekusi `pilot:migrate --commit` dibungkus dalam satu transaksi database: jika terjadi kegagalan di tengah proses, seluruh perubahan otomatis di-*rollback*.
- Jika batch master (`customers`, `vehicles`, `spareparts`, `suppliers`) telah *committed* namun ditemukan kesalahan pemetaan sumber sebelum bertransaksi:
  ```powershell
  php artisan pilot:rollback-migration {batch_uuid}
  ```
- Jika terdapat selisih pada `opening_balance` setelah opname fisik, jangan merusak *immutable stock ledger*; buat dokumen **Stock Opname** resmi di `/inventory` dan setujui melalui akun Manajer/Owner.

---

## 4. Mengulang Sinkronisasi & Memproses Event Gagal dengan Aman

- **Outbox Riwayat Servis Tertunda/Gagal**: Buka halaman **Monitoring Integrasi** (`/integrations`) dan klik **Kirim Ulang**, atau jalankan command idempoten:
  ```powershell
  php artisan integrations:process-outbox
  ```
- **Queue Worker Gagal**: Periksa `php artisan queue:failed`, perbaiki penyebab gangguan konektivitas, lalu jalankan `php artisan queue:retry all` (seluruh job memiliki proteksi `idempotency_key` / `client_draft_uuid` sehingga aman dari duplikasi).

---

## 5. Mengatasi Transaksi Pembayaran Gantung & Pencatatan Manual Saat Gangguan

1. **Status Pembayaran Tidak Jelas**:
   - Periksa log masuk pada tabel **Log Inbound Webhook** di `/integrations` berdasarkan `provider_transaction_id`.
   - Cocokkan mutasi rekening bank bengkel aktual sebelum Kasir mengklik **Setujui** pada `/dp-payments` atau mencatat pembayaran di `/invoices/{id}`.
2. **Prosedur Kontinuitas Manual Saat Listrik/Internet Padam**:
   - Service Advisor mencatat penerimaan kendaraan & persetujuan pelanggan pada formulir WO kertas bernomor darurat sementara; Mekanik tetap dapat mencatat progres melalui **Draft Lokal Offline** di aplikasi Flutter.
   - Kasir menerbitkan tanda terima sementara bernomor urut darurat.
   - Setelah sistem pulih, input secara berurutan (Check-in → WO → Estimasi + Konfirmasi Manual SA disertai nomor formulir darurat pada kolom catatan → Pengeluaran Stok → Invoice → Pembayaran) lalu jalankan `php artisan pilot:reconcile {tenant_slug}` di akhir shift.
