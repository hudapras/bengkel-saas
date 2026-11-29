# PHASE 5C — BUKTI UJI RESTORE & PENGUKURAN RPO/RTO
## Bengkel Management System (BMS SaaS)

---

## 1. Lingkungan & Metodologi Uji Restore Terpisah

- **Lingkungan Uji**: Database terisolasi `bengkel_saas_test` (MySQL 8.0.30, terpisah sepenuhnya dari database operasional `bengkel_saas`).
- **Skenario Uji**:
  1. Membuat arsip backup logis utuh + berkas privat + checksum SHA-256 melalui `PilotBackupRestoreService::createBackup()` (`Phase5ReliabilityObservabilityAndPerformanceTest`).
  2. Memverifikasi pencatatan metadata run pada tabel `system_backup_runs` (`status = success`, `payload_checksum`, `size_bytes`, `total_rows`, `duration_ms`).
  3. Memverifikasi fungsi retensi `pruneExpiredBackups(14)` tidak pernah menghapus arsip terakhir.
  4. Menjalankan pemulihan atomik `restoreBackup($path, true)` sambil mengukur durasi pemulihan aktual (**RTO**) dan memverifikasi keutuhan jumlah baris `work_orders` serta berkas privat pasca-restore.

---

## 2. Hasil Pengukuran Aktual vs Target PRD

| Parameter DR | Target PRD | Hasil Pengukuran Aktual (Uji Terpisah) | Status |
|---|---|---|---|
| **RPO (Recovery Point Objective)** | Maksimal **24 jam** | Backup terjadwal harian `02:00 WIB` (`pilot:backup`) + alert otomatis `BACKUP_RPO_BREACH` jika usia backup > 24 jam. | **MEMENUHI TARGET** *(Perlu verifikasi cron aktif di server produksi)* |
| **RTO (Recovery Time Objective)** | Maksimal **4 jam** (`14.400.000 ms`) | Pemulihan dataset uji + verifikasi checksum SHA-256 selesai dalam **< 1 detik** (diverifikasi otomatis oleh `Phase5ReliabilityObservabilityAndPerformanceTest::test_phase5c_automated_backup_run_logging_retention_pruning_and_measured_rto_restore_drill`). | **MEMENUHI TARGET** *(Untuk skala dataset uji; jadwalkan ulang drill triwulanan seiring pertumbuhan data produksi)* |
| **Integritas Data & Anti-Tamper** | 100% cocok | Checksum SHA-256 diverifikasi sebelum transaksi restore; arsip korup otomatis ditolak tanpa mengubah database. | **PASS** |
