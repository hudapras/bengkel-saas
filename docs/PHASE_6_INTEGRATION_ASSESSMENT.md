# PHASE 6F — INTEGRATION EXPANSION ASSESSMENT
## Bengkel Management System (BMS SaaS)

**Prinsip Arsitektur Wajib**:
1. Tidak ada integrasi baru yang otomatis wajib dibangun tanpa permintaan bisnis nyata dan persetujuan Pemilik Produk.
2. **Dilarang keras** melakukan integrasi langsung ke database sistem lain (*zero shared database*). Seluruh integrasi wajib melalui REST/Webhook API ber-kontrak, idempoten, ber-retry & dead-letter queue, serta tercatat di `audit_logs`.
3. **Aplikasi Manajemen Kendaraan** tetap menjadi *source of truth* data kendaraan, dan **BMS Bengkel** tetap menjadi *source of truth* riwayat servis & transaksi bengkel.

---

## Evaluasi Calon Integrasi Eksternal

| Calon Integrasi | Prioritas Rekomendasi | Tujuan Bisnis & Arah Data | Kontrak API, Auth, Idempotency, & Retry/DLQ | Risiko, Biaya, & Acceptance Criteria |
|---|---|---|---|---|
| **1. Sistem Akuntansi (Jurnal / Accurate / Xero)** | **P1 (Tinggi)** | Sinkronisasi jurnal penjualan invoice, penerimaan kas/DP, HPP sparepart, & pembelian PO dari BMS (sumber) ke Akuntansi (tujuan). | REST API + OAuth2; `idempotency_key` berbasis `invoice_uuid`/`payment_uuid`; Outbox pattern + exponential backoff + dead-letter queue; resolusi konflik: BMS otoritatif untuk dokumen operasional, koreksi hanya via Void/Refund. | Biaya langganan API akuntansi per tenant; risiko selisih kode akun (COA mapping). AC: 100% invoice sah & refund tersinkron tanpa jurnal ganda. |
| **2. Sistem Perpajakan (e-Faktur / CoreTax)** | **P2 (Sedang)** | Ekspor/pengiriman faktur pajak keluaran untuk bengkel PKP (sumber: BMS Invoice + NPWP pelanggan/armada). | REST API PJAP resmi / ekspor CSV/XML terstruktur; autentikasi sertifikat/OAuth2; idempotency per `invoice_number`; audit log penerbitan NSFP. | Biaya PJAP per transaksi; regulasi pajak berubah berkala (butuh verifikasi konsultan pajak). AC: validasi NPWP, DPP, & PPN 100% cocok dengan invoice. |
| **3. SSO / Identity Provider Tambahan (Google Workspace / Azure AD OIDC)** | **P2 (Sedang)** | Mempermudah login korporasi untuk grup bengkel besar & perusahaan armada enterprise. | OpenID Connect (OIDC) Authorization Code + PKCE; pemetaan klaim email/role tetap terikat `tenant_id` di server BMS. | Risiko salah pemetaan tenant jika domain email umum dipakai (wajib domain terverifikasi). AC: user non-terdaftar tidak otomatis mendapat akses tenant. |
| **4. Penyedia Notifikasi Tambahan (Email Transaksional SMTP/SES & Push FCM)** | **P1 (Tinggi)** | Alternatif hemat biaya di samping WhatsApp untuk invoice, pengingat servis, & notifikasi mobile mekanik/pelanggan. | Adapter pattern (identik dengan `WhatsAppProviderInterface`); Queue + bounded retry + opt-out check. | Biaya jauh lebih rendah dari WhatsApp (< \$0,10 per 1.000 email); risiko spam/deliverability (wajib SPF/DKIM/DMARC). AC: email reset password & invoice terkirim < 30 detik. |
| **5. Sistem CRM Eksternal** | **P3 (Rendah)** | Sinkronisasi segmen pelanggan loyal & kampanye promosi. | Webhook outbound BMS (`customer.updated`, `work_order.completed`) dengan HMAC-SHA256; wajib menghormati `customers.communication_opt_in`. | Risiko privasi PII pelanggan. AC: pelanggan opt-out tidak pernah diekspor untuk kampanye pemasaran. |
| **6. Manajemen Armada Eksternal (GPS / Telematics Odometer)** | **P2 (Sedang)** | Memperbarui odometer unit armada otomatis via Aplikasi Kendaraan untuk akurasi pengingat servis & garansi. | **Tetap melalui Aplikasi Kendaraan** sebagai hub sumber kendaraan → BMS menerima pembaruan odometer dengan validasi anomali `odometer_needs_verification`. | Biaya API telematics per kendaraan. AC: odometer mundur otomatis ditandai verifikasi manual, tidak menimpa data historis WO. |
