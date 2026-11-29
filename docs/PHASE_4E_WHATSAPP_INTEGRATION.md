# PHASE 4E — AUTOMATIC WHATSAPP BUSINESS API (F-21)
## Bengkel Management System (BMS SaaS)

**Status Subfase**: `COMPLETED` (Terverifikasi di Sandbox/Mock Adapter — Menunggu Persetujuan Akun WhatsApp Business Resmi untuk Production)

---

## 1. Arsitektur Adapter & Keamanan Kredensial

1. **Adapter Pattern (`WhatsAppProviderInterface`)**:
   - `SandboxWhatsAppProvider`: Provider deterministik untuk pengembangan, staging, dan CI tanpa mengklaim koneksi live ke nomor produksi yang belum disetujui Meta/BSP.
   - `HttpWhatsAppCloudProvider`: Adapter HTTP untuk WhatsApp Cloud API / BSP resmi menggunakan `Http::withToken(...)` di sisi backend.
2. **Keamanan Kredensial & Webhook**:
   - `api_token` dan `webhook_secret` pada `TenantWhatsAppSetting` dienkripsi di database (`encrypted` cast) serta disembunyikan melalui `$hidden = ['api_token', 'webhook_secret']` sehingga **tidak pernah** dikirim ke aplikasi Flutter maupun respons JSON frontend.
   - Endpoint webhook publik `POST /api/v1/webhooks/whatsapp/{provider}` memverifikasi HMAC-SHA256 signature (`X-WhatsApp-Signature` / `X-Hub-Signature-256`) dan menyensor field sensitif (`***REDACTED***`) pada `whatsapp_webhook_logs`.

---

## 2. Queue, Bounded Retry, Idempotency, & Kejujuran Status

1. **Pengiriman via Queue (`SendWhatsAppMessageJob`)**:
   - Pesan baru selalu dibuat dengan status jujur `queued` (bukan langsung `sent` sebelum dikonfirmasi provider!).
   - Baru beralih menjadi `sent` apabila provider mengembalikan `accepted = true` beserta `provider_message_id`.
   - Percobaan gagal dibatasi oleh `max_attempts` (default `3`) agar tidak memicu infinite retry loop.
   - `idempotency_key` unik per `[tenant_id, idempotency_key]` mencegah pengiriman ganda pada event yang sama.
2. **Penanganan Template & Opt-Out Pelanggan**:
   - Template berstatus `rejected` atau `unavailable` ditandai `failed` dengan pesan alasan eksplisit.
   - Mendukung 8 event operasional (`booking_confirmed`, `booking_reminder`, `dp_verified`, `estimate_sent`, `additional_work_requested`, `ready_for_pickup`, `invoice_issued`, `service_reminder`).
   - Pelanggan yang membalas `STOP` / `BERHENTI` melalui webhook otomatis tercatat `communication_opt_in = false` (`communication_opted_out_at` terisi) dan diblokir dari pengiriman otomatis berikutnya.
