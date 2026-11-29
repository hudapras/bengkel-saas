# PHASE 4F — ONLINE INVOICE PAYMENT GATEWAY (F-22)
## Bengkel Management System (BMS SaaS)

**Status Subfase**: `COMPLETED` (Terverifikasi di Sandbox Gateway Connector — Menunggu Kredensial Merchant Live untuk Production)

---

## 1. Arsitektur Konektor Tunggal (Zero Duplicate Gateway)

1. **Berbagi Konektor dengan DP Booking (`PaymentGatewayInterface` & `SandboxPaymentGatewayProvider`)**:
   - Pembayaran online Invoice menggunakan kontrak `PaymentGatewayInterface` dan provider `SandboxPaymentGatewayProvider` yang **persis sama** dengan pembayaran DP Booking, tanpa menduplikasi kelas gateway.
   - Menggunakan arsitektur *Direct Merchant Settlement*: penyelesaian dana diarahkan ke akun merchant bengkel masing-masing (`TenantDpSetting`), tidak mencampur dana transaksi bengkel dengan biaya langganan platform SaaS.
   - Secret key webhook disimpan di server (`TenantDpSetting.webhook_secret`, `$hidden`) dan tidak pernah dikirim ke Flutter ataupun tampilan klien.

---

## 2. Alur Pembayaran, 9 Kasus Edge, & Rekonsiliasi

1. **Permintaan Sesi Pembayaran (`POST /api/v1/invoices/{invoice}/online-payments`)**:
   - Mendukung pembayaran penuh maupun pembayaran parsial (`0 < amount <= balance_due`) dengan `idempotency_key`.
   - Membuat baris `payments` berstatus `pending` (`payment_method = 'payment_gateway'`, `provider_transaction_id`, `checkout_url`, `expires_at`) tanpa memotong `balance_due` sebelum konfirmasi webhook sah.
2. **Penanganan 9 Skenario Kritis**:
   - **Berhasil (`success`)**: Memperbarui status pembayaran menjadi `success`, mengurangi `balance_due`, mengubah status invoice menjadi `partially_paid` (jika parsial) atau `paid` (jika lunas), serta membuka gerbang penyelesaian Work Order.
   - **Gagal (`failed`) & Kedaluwarsa (`expired`)**: Memperbarui status `Payment` tanpa memotong saldo tagihan.
   - **Webhook Duplikat**: Event ber-`event_id` sama atau transaksi yang sudah `success` diabaikan secara idempoten (`duplicate_ignored`).
   - **Signature Tidak Sah**: Ditolak dengan HTTP `401` dan dicatat di `payment_webhook_logs` (`signature_valid = false`).
   - **Pembayaran Masuk Terlambat Setelah Invoice Lunas / Void**: Dicatat jujur pada `overpayment_amount` sebagai kelebihan bayar yang siap di-refund sehingga rekonsiliasi kas tetap presisi.
   - **Refund Pembayaran Online**: Memanggil `refundTransaction()` pada konektor gateway yang sama, mencatat `payment_refunds` ber-jejak audit, dan menghitung ulang saldo invoice.
   - **Error Jaringan Provider**: Kegagalan komunikasi saat pembuatan sesi checkout melakukan rollback atomik dan mengembalikan pesan validasi terkendali tanpa meninggalkan transaksi menggantung yang korup.
