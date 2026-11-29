# Panduan Eksekusi Migrasi Data & Cutover — PHASE 3 (`PHASE_3_MIGRATION_GUIDE.md`)

> [!IMPORTANT]
> **Aturan Keselamatan Produksi**: Dilarang menjalankan migrasi final (`--commit`) ke lingkungan produksi tanpa **backup database yang telah diuji restore** dan **persetujuan tertulis pemilik bengkel** atas hasil *Dry-Run*.

---

## 1. Perintah CLI Migrasi & Rekonsiliasi

Seluruh proses migrasi dilengkapi *checksum* SHA-256 anti-impor ganda, transaksi atomik database, dan pencatatan pada tabel `pilot_migration_batches` + `audit_logs`:

```powershell
# 1. Preview & Validasi (Dry-Run — default aman, tidak menulis ke tabel operasional)
php artisan pilot:migrate {tenant_slug} {entity_type} {csv_path} --dry-run

# Contoh urutan eksekusi Dry-Run menggunakan berkas CSV sampel realistis 2 cabang yang telah disediakan:
php artisan pilot:migrate bengkel-maju-jaya-demo suppliers storage/app/pilot_samples/01_suppliers.csv --dry-run
php artisan pilot:migrate bengkel-maju-jaya-demo customers storage/app/pilot_samples/02_customers.csv --dry-run
php artisan pilot:migrate bengkel-maju-jaya-demo vehicles storage/app/pilot_samples/03_vehicles.csv --dry-run
php artisan pilot:migrate bengkel-maju-jaya-demo spareparts storage/app/pilot_samples/04_spareparts.csv --dry-run
php artisan pilot:migrate bengkel-maju-jaya-demo opening_balances storage/app/pilot_samples/05_opening_balances.csv --dry-run

# 2. Eksekusi Migrasi Final (HANYA setelah Dry-Run 0 error & disetujui pemilik bengkel)
php artisan pilot:migrate bengkel-maju-jaya-demo customers storage/app/pilot/customers.csv --commit

# 3. Rollback Batch Master (jika ditemukan kekeliruan pemetaan sebelum transaksi berjalan)
php artisan pilot:rollback-migration {batch_uuid}

# 4. Rekonsiliasi Saldo Stok & Invoice Pasca-Cutover
php artisan pilot:reconcile bengkel-maju-jaya-demo
```

---

## 2. Sepuluh Langkah Prosedur Dry-Run & Cutover Resmi

1. **Backup Data Sumber & Database Target**: Simpan salinan berkas asli pemilik bengkel (read-only) dan jalankan `mysqldump` pada database target.
2. **Eksekusi Dry-Run Tahap 1**: Jalankan `pilot:migrate ... --dry-run` sesuai urutan ketergantungan (`suppliers` → `customers` → `vehicles` → `spareparts` → `opening_balances`).
3. **Validasi Laporan Error & Pemeriksaan Manual**: Tinjau output error per baris dan daftar `manual_reviews` (mis. telepon/plat ganda) bersama admin bengkel.
4. **Perbaikan Berkas Sumber & Mapping**: Bersihkan baris sumber yang salah ketik tanpa menggabungkan identitas pelanggan yang belum dikonfirmasi pemilik bengkel.
5. **Dry-Run Ulang**: Pastikan seluruh berkas menghasilkan `error_count = 0`.
6. **Persetujuan Pemilik Data**: Mintakan tanda tangan pada formulir `docs/PHASE_3_MIGRATION_REPORT_TEMPLATE.md`.
7. **Backup Sebelum Cutover**: Ambil snapshot database tepat sebelum `--commit`.
8. **Eksekusi Migrasi Final (`--commit`)**: Jalankan perintah `--commit`; sistem otomatis mengunci *checksum* SHA-256 berkas agar tidak dapat terimpor dua kali.
9. **Stock Opname Fisik & Rekonsiliasi**: Lakukan pencocokan fisik rak gudang per cabang dan jalankan `php artisan pilot:reconcile {tenant_slug}` hingga berstatus `PASS` (`0` selisih).
10. **Arsip Dokumentasi Hasil**: Simpan `batch_uuid` dan laporan hasil migrasi ke arsip pilot bengkel.
