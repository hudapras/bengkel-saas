# Arsitektur Pembayaran & Uang Muka (DP Booking) — PHASE 2

Dokumen ini menetapkan aturan bisnis, akuntansi uang muka, verifikasi transfer manual, dan kontrak adapter Payment Gateway untuk pembayaran pelanggan bengkel.

---

## 1. Pemisahan Tegas Sistem Pembayaran
1. **Pembayaran Pelanggan Bengkel (DP Booking & Pelunasan Invoice)**: Dana pelanggan ditujukan langsung untuk operasional/rekening masing-masing bengkel (*tenant*).
2. **Langganan SaaS Platform**: Dikelola terpisah pada level platform dan tidak pernah dicampur ke buku kas/pembayaran bengkel.

---

## 2. Aturan Akuntansi Uang Muka (DP)
- DP yang diterima (`booking_payments.status = 'success'`) dicatat sebagai **Titipan / Uang Muka Pelanggan**, **bukan** diakui sebagai penjualan jasa/suku cadang sebelum dialokasikan secara resmi ke Invoice pada Phase 2D.
- Pada **Transfer Bank Manual**:
  - Mengunggah bukti transfer mengubah status pembayaran menjadi `waiting_verification` (**bukan** `success`).
  - Selama berstatus `waiting_verification`, slot booking yang ditahan **tidak boleh dilepas otomatis** oleh proses kedaluwarsa.
  - Hanya setelah Kasir/Owner melakukan pemeriksaan dan menyetujui bukti transfer (`verified_by`, `verified_at`), status pembayaran berubah menjadi `success` dan status booking berubah menjadi `confirmed`.

---

## 3. Arsitektur Adapter Payment Gateway (Fondasi Phase 2A & Sandbox Phase 2G)
Kontrak antarmuka disiapkan agar provider dapat diganti tanpa mengubah logika bisnis Booking:
- `App\Contracts\PaymentGatewayInterface`: `createCheckoutSession()`, `verifyWebhookSignature()`, `queryTransactionStatus()`, `refundTransaction()`.
- Tidak ada *secret key* yang pernah dikirim ke frontend Blade maupun aplikasi Flutter.
- Setiap transaksi dan webhook dilindungi `idempotency_key` serta `provider_transaction_id` untuk menangkal pemrosesan ganda, pembayaran terlambat, atau pembayaran setelah slot kedaluwarsa.
