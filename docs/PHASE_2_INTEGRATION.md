# Dokumentasi Integrasi Riwayat Servis & Webhook Payment Gateway — PHASE 2G (`docs/PHASE_2_INTEGRATION.md`)

Modul **PHASE 2G** telah terimplementasi penuh dan teruji otomatis:

1. **Outbox Riwayat Servis Otomatis (`IntegrationOutbox` & `VehicleIntegrationService`)**:
   - Ketika Work Order mencapai status `completed`, `WorkOrderStateMachine` otomatis membuat entri unik pada `integration_outboxes` (`idempotency_key = WO-HIST-{wo_uuid}`) memuat `external_vehicle_id`, tanggal servis, `odometer_in`, `odometer_out`, jasa yang dikerjakan, suku cadang yang diganti, serta rekomendasi servis berikutnya.
   - **Jaminan Non-Blocking**: Kegagalan atau *timeout* pada Aplikasi Kendaraan eksternal ditangkap dengan aman tanpa membatalkan penyelesaian Work Order; status outbox dicatat sebagai `retrying` dengan jadwal percobaan ulang bertahap oleh `DispatchServiceHistoryOutboxJob` (`php artisan integrations:process-outbox`).
2. **Payment Gateway Sandbox & Inbound Webhook HMAC-SHA256 (`BookingDpService` & `PaymentWebhookApiController`)**:
   - Pembuatan sesi pembayaran (`payment_method = payment_gateway`) menghasilkan `provider_transaction_id` dan `checkout_url` tanpa pernah mengekspos `webhook_secret` ke klien.
   - Endpoint `POST /api/v1/webhooks/payment-gateway/sandbox` memverifikasi signature `X-Sandbox-Signature` (`HMAC-SHA256`), menolak signature tidak sah (`401`), mencatat seluruh trafik ke `payment_webhook_logs`, mengabaikan event duplikat secara idempoten, serta melindungi slot booking yang telah dibatalkan dari aktivasi ulang diam-diam.
