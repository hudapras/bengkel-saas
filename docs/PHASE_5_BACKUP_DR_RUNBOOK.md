# PHASE 5C — BACKUP & DISASTER RECOVERY RUNBOOK
## Bengkel Management System (BMS SaaS)

---

## 1. Kebijakan Backup, Retensi, & Monitoring

- **Jadwal Otomatis**: `php artisan pilot:backup` terjadwal setiap hari pukul **02:00 WIB** melalui Laravel Scheduler (`routes/console.php`).
- **Cakupan Arsip**: Seluruh tabel bisnis Multi-Tenant + seluruh berkas privat (`TenantFile`: foto check-in, QC, bukti bayar, surat jalan GRN) dalam format terverifikasi **SHA-256 checksum**.
- **Retensi Otomatis**: Default **14 hari** di staging (`--retention-days=14`) dan **30 hari** di production (`BMS_BACKUP_RETENTION_DAYS=30`), dengan proteksi *fail-safe* yang selalu mempertahankan minimal 1 arsip sah terbaru.
- **Monitoring & Alert Kegagalan**: Setiap eksekusi dicatat pada tabel `system_backup_runs` (`status: success|failed`, `duration_ms`, `size_bytes`, `total_rows`, `files_count`, `payload_checksum`). Kegagalan memicu log `CRITICAL` (`[BMS-BACKUP-FAILED]`) dan alert `BACKUP_FAILED` / `BACKUP_RPO_BREACH` di `/platform/monitoring`.
- **Target PRD**: **RPO maksimal 24 jam** | **RTO maksimal 4 jam**.

---

## 2. Prosedur Restore Standar

1. Aktifkan mode perawatan: `php artisan down --retry=60`.
2. Verifikasi keutuhan & checksum arsip tanpa memodifikasi database:
   ```bash
   php artisan pilot:restore backups/pilot-backup-<scope>-<timestamp>.json --verify-only
   ```
3. Jalankan pemulihan atomik (pada lingkungan terpisah atau saat darurat setelah persetujuan tertulis):
   ```bash
   php artisan pilot:restore backups/pilot-backup-<scope>-<timestamp>.json --force
   ```
4. Jalankan rekonsiliasi saldo stok & invoice:
   ```bash
   php artisan pilot:reconcile <tenant-slug>
   ```
5. Verifikasi `GET /api/v1/health` mengembalikan `status: ok`, lalu aktifkan kembali layanan: `php artisan up`.

---

## 3. Runbook Pemulihan 7 Skenario Insiden

### Runbook 1 — Database Failure
1. **Deteksi**: `/api/v1/health` mengembalikan HTTP `503` (`database: fail`) atau alert `DB_CONNECTION_DOWN`.
2. **Tindakan Segera**: Periksa layanan MySQL (`systemctl status mysql` / Laragon MySQL), disk penuh, dan slow query lock (`SHOW FULL PROCESSLIST`).
3. **Pemulihan**: Jika instance rusak/korup, provision instance MySQL pengganti, jalankan `php artisan migrate --force`, lalu pulihkan data dari arsip backup terbaru (Bagian 2).

### Runbook 2 — Storage Failure
1. **Deteksi**: `/api/v1/health` melaporkan `storage: fail`, alert `STORAGE_CAPACITY_HIGH (>=85%)`, atau berkas privat gagal diunduh.
2. **Tindakan Segera**: Cek kapasitas disk (`df -h`), permission folder `storage/app/private`, dan log error.
3. **Pemulihan**: Bersihkan log/cache sementara yang aman, perbesar volume disk, dan pulihkan berkas privat yang hilang dari arsip backup terbaru (yang menyertakan payload berkas base64 + SHA-256).

### Runbook 3 — Queue Berhenti
1. **Deteksi**: Alert `QUEUE_FAILED_JOBS` atau `queue.backlog_count` meningkat di `/platform/monitoring`.
2. **Tindakan Segera**: Periksa proses Supervisor (`supervisorctl status bms-worker:*`).
3. **Pemulihan**: Restart worker (`supervisorctl restart bms-worker:*`), inspeksi kegagalan (`php artisan queue:failed`), dan jalankan ulang job yang aman (`php artisan queue:retry all` — seluruh job WhatsApp & Outbox bersifat idempoten).

### Runbook 4 — Scheduler Tidak Berjalan
1. **Deteksi**: `scheduler.age_minutes` di `/platform/monitoring` > 15 menit (command `ops:heartbeat` tidak memperbarui `bms:scheduler:last_heartbeat_at`).
2. **Tindakan Segera**: Periksa entri cron sistem (`* * * * * php /path/artisan schedule:run >> /dev/null 2>&1`).
3. **Pemulihan**: Jalankan `php artisan schedule:run` secara manual untuk memverifikasi, lalu perbaiki service cron/systemd timer.

### Runbook 5 — Gangguan Aplikasi Kendaraan
1. **Deteksi**: Alert `VEHICLE_OUTBOX_DEAD_LETTER` atau meningkatnya `integration_outboxes` berstatus `retry_scheduled`.
2. **Tindakan Segera**: Pastikan operasional bengkel (WO, QC, Invoice, Kasir) tetap berjalan normal karena arsitektur **Outbox non-blocking** memisahkan penyelesaian WO dari ketersediaan API eksternal.
3. **Pemulihan**: Setelah API Aplikasi Kendaraan pulih, jalankan `php artisan integrations:process-outbox` atau klik tombol **Coba Ulang** pada halaman `/integrations`.

### Runbook 6 — Gangguan WhatsApp Provider
1. **Deteksi**: Pesan pada `whatsapp_outbound_messages` berhenti di status `failed` setelah mencapai `max_attempts`, atau webhook ditolak.
2. **Tindakan Segera**: Periksa status layanan BSP/Meta Cloud API dan validitas `api_token` (tanpa mengekspos token di log).
3. **Fallback Operasional**: Service Advisor tetap dapat menggunakan tautan manual `Kirim via WhatsApp ↗` (`wa.me`) di halaman `/notifications` sementara provider otomatis dipulihkan, lalu gunakan `POST /api/v1/whatsapp/messages/{message}/retry`.

### Runbook 7 — Gangguan Payment Gateway
1. **Deteksi**: Kegagalan sesi checkout online atau lonjakan `rejected_payment_webhooks_24h`.
2. **Tindakan Segera**: Periksa kecocokan `webhook_secret` dan status layanan gateway.
3. **Fallback & Rekonsiliasi**: Kasir tetap dapat menerima pembayaran Tunai, EDC, QRIS statis, atau Transfer Manual. Jika pembayaran online masuk terlambat setelah pelunasan kasir, sistem otomatis mencatat kelebihan bayar di `overpayment_amount` untuk diproses refund ber-audit trail.
