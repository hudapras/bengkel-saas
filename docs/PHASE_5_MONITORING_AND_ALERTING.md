# PHASE 5D — MONITORING, CORRELATION ID, & ALERTING
## Bengkel Management System (BMS SaaS)

---

## 1. Correlation ID End-to-End

- Middleware global [CorrelationIdMiddleware.php](file:///c:/laragon/www/bengkl-new/app/Http/Middleware/CorrelationIdMiddleware.php) membangkitkan atau meneruskan header `X-Correlation-ID` (`UUIDv7`) pada setiap request Web & API.
- Correlation ID otomatis disuntikkan ke:
  1. Header respons HTTP (`X-Correlation-ID`).
  2. Konteks log terstruktur (`Log::withContext(['correlation_id' => ...])`).
  3. Panggilan HTTP keluar ke Aplikasi Kendaraan (`HttpVehicleApiClient` mengirim `X-Correlation-ID`).

---

## 2. Endpoint Health Check Aman & Dashboard Monitoring Platform

1. **Public Safe Health Check (`GET /api/v1/health`)**:
   - Memeriksa konektivitas Database (`SELECT 1` + latency ms), Cache, dan Storage.
   - Mengembalikan HTTP `200` (`status: ok`) atau `503` (`status: degraded`) **tanpa membocorkan** nama database, host, kredensial, versi PHP, maupun data tenant.
2. **Super Admin Monitoring Dashboard (`/platform/monitoring` & `GET /api/v1/platform/observability`)**:
   - Dilindungi middleware `platform.admin` (non-SuperAdmin ditolak `403`).
   - Memantau 11 indikator operasional: HTTP 5xx error rate, slow requests (> 2 detik), DB latency, queue backlog, `failed_jobs`, scheduler heartbeat (`ops:heartbeat` tiap menit), webhook gagal 24 jam, outbox integrasi kendaraan, status backup terakhir (`system_backup_runs`), kapasitas disk & memori PHP, serta mode provider WhatsApp & Payment Gateway.

---

## 3. Daftar Alert Kritis (Anti Alert-Fatigue)

| Kode Alert | Severity | Kondisi Pemicu | Runbook Acuan |
|---|---|---|---|
| `DB_CONNECTION_DOWN` | `CRITICAL` | Ping database gagal | Runbook 1 — Database Failure |
| `BACKUP_FAILED` | `CRITICAL` | Run backup terakhir berstatus `failed` | Runbook 1 — Database Failure |
| `HIGH_HTTP_5XX_RATE` | `CRITICAL` | Rasio 5xx > 5% (minimal 20 request/jam) | Operational Support Manual |
| `BACKUP_RPO_BREACH` | `HIGH` | Usia backup sukses terakhir > 24 jam | Runbook 1 — Database Failure |
| `QUEUE_FAILED_JOBS` | `HIGH` | `failed_jobs > 0` | Runbook 3 — Queue Berhenti |
| `VEHICLE_OUTBOX_DEAD_LETTER` | `HIGH` | Outbox riwayat servis `dead_letter > 0` | Runbook 5 — Gangguan Aplikasi Kendaraan |
| `STORAGE_CAPACITY_HIGH` | `HIGH` | Penggunaan disk >= 85% | Runbook 2 — Storage Failure |
