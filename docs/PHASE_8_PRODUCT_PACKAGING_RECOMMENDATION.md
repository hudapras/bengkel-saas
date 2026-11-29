# PHASE 8F — PRODUCT PACKAGING & COMMERCIAL READINESS RECOMMENDATION
## Bengkel Management System (BMS SaaS)

**Catatan**: Dokumen ini merupakan **rekomendasi struktur paket berbasis biaya & penggunaan** untuk disetujui Pemilik Produk — bukan penetapan harga sepihak.

---

## Rekomendasi Segmentasi Paket & Entitlement

| Lapisan Paket | Profil Bengkel Sasaran | Fitur Utama yang Termasuk | Batas Penggunaan Wajar (Usulan) | Kisaran Biaya Infra Internal/Tenant |
|---|---|---|---|---|
| **Paket Dasar (Starter)** | Bengkel mandiri 1 cabang | Core Phase 1–3: Booking/DP, Check-in, WO, Estimasi OTP, Inventori, Kasir/Invoice, Notifikasi WA Manual, Mobile Mekanik. | 1 cabang, <= 10 user, 2 GB storage. | ~Rp 110rb–200rb/bln |
| **Paket Pro (Growth)** | Bengkel berkembang 2–5 cabang | Semua Paket Dasar + Phase 4: QC Lanjutan, Purchasing penuh, Pengingat Servis, Laporan Lanjutan `.xlsx`/`.pdf`, Garansi Servis, Executive BI. | 2–5 cabang, <= 35 user, 10 GB storage. | ~Rp 180rb–350rb/bln |
| **Paket Enterprise / Armada** | Jaringan bengkel & layanan B2B armada | Semua Paket Pro + Advanced Fleet Multi-Tier & Monthly Statement, `V2-13` Analisis Armada, SSO OIDC (bila disetujui), dukungan SLA prioritas. | 10+ cabang, <= 100 user, 50 GB storage. | ~Rp 350rb–700rb/bln |
| **Add-On Berbayar (Usage-Based)** | Opsional sesuai kebutuhan | 1. Kuota WhatsApp Business API otomatis (pass-through biaya percakapan + margin transparan).<br>2. Tambahan storage foto per 10 GB.<br>3. Add-on `V2-14` Bantuan AI (bila memakai LLM berbayar) & Integrasi Akuntansi. | Dikontrol ketat via `tenant_feature_flags`. | Sesuai pemakaian aktual |

## Aturan Perlindungan Data Saat Perubahan Paket (Upgrade / Downgrade / Expired)
1. **Nol Kehilangan Data**: Perubahan paket atau masa langganan habis **tidak pernah menghapus** data transaksi, foto, ataupun riwayat pelanggan milik tenant.
2. **Akses Baca & Ekspor Tetap Terjaga**: Saat expired, mode read-only & ekspor data tetap terbuka (`BMS_ALLOW_READONLY_WHEN_EXPIRED=true`) sampai ada kebijakan tertulis yang disetujui.
3. **Audit Trail**: Setiap perubahan entitlement & feature flag dicatat otomatis pada `audit_logs`.
