# PHASE 8H — DATA GOVERNANCE, PRIVACY, & LIFECYCLE POLICY
## Bengkel Management System (BMS SaaS)

---

## Matriks Kebijakan Siklus Hidup Data (Data Lifecycle Matrix)

| Kategori Data | Tujuan Pemrosesan | Kontrol Akses | Retensi Standar | Mekanisme Penghapusan / Anonimisasi | Penanggung Jawab |
|---|---|---|---|---|---|
| **Transaksi Inti (WO, Estimasi, Invoice, Pembayaran, Mutasi Stok)** | Operasional bengkel, garansi, & kewajiban pembukuan/audit. | Tenant + Cabang + RBAC; dokumen finansial tidak boleh dihapus fisik (hanya Void/Refund). | Minimal **5–10 tahun** (arsip dingin setelah > 2 tahun bila diperlukan). | Tidak dihapus sepihak agar tidak merusak integritas audit & pembukuan. | Owner Bengkel & Platform Admin |
| **Foto Check-in, QC, Bukti Bayar, & Surat Jalan (`tenant_files`)** | Bukti kondisi kendaraan & verifikasi pembayaran. | Disk privat non-publik melalui `TenantStorageService` ACL. | **24 bulan** aktif; dapat diarsipkan ke cold storage setelahnya. | Penghapusan aman file privat setelah masa retensi berakhir + log audit. | Platform DevOps & Owner |
| **Data Pribadi Pelanggan (PII: Nama, Telepon, Email, Alamat)** | Identifikasi layanan, notifikasi, & persetujuan estimasi. | Staf berizin pada tenant terkait; opt-out komunikasi dihormati. | Selama relasi pelanggan aktif. | Permintaan koreksi/penghapusan PII dilakukan melalui prosedur **anonimisasi kontak** ber-audit trail tanpa merusak histori angka invoice. | Owner Bengkel (Data Controller) |
| **Konteks & Saran Bantuan AI (`ai_assistant_suggestions`)** | Saran pemeriksaan awal & peningkatan kualitas. | Staf cabang terkait + isolasi tenant; PII telepon/email/nama/harga disensor sebelum pemrosesan. | **12 bulan**. | Purging terjadwal > 12 bulan; dilarang dipakai melatih model pihak ketiga tanpa DPA sah. | Platform Security & AI Lead |
| **Log Webhook & Integrasi (`*_webhook_logs`, `integration_events`)** | Debugging, anti-replay, & rekonsiliasi. | Super Admin / Admin Integrasi; field secret disensor (`***REDACTED***`). | **90 hari** online; arsip/purge setelah 180 hari. | Pruning otomatis terjadwal. | Platform DevOps |
| **Data Lokasi GPS & Perangkat IoT (`V2-15`)** | **TIDAK DIKUMPULKAN SAAT INI** (`BLOCKED`). | N/A | Maksimal **30–90 hari** bila diaktifkan di masa depan dengan opt-in eksplisit. | Penghapusan otomatis + tombol pencabutan izin instan oleh pemilik kendaraan. | Product Owner & Security Lead |
| **Audit Log (`audit_logs`)** | Jejak forensik & kepatuhan administratif. | Read-only (immutable) untuk Owner / Super Admin sesuai cakupan. | Minimal **3–5 tahun**. | Tidak boleh diubah atau dihapus oleh pengguna biasa. | Platform Security |
