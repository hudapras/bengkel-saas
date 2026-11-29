# Pertanyaan Terbuka & Konfigurasi Sementara (Open Questions)

Sesuai aturan pengembangan Bagian 14:
> *"Jika terdapat kebutuhan yang belum dijelaskan dalam PRD, jangan membuat asumsi bisnis secara diam-diam. Catat sebagai pertanyaan terbuka dan gunakan implementasi sementara yang mudah dikonfigurasi."*

Dokumen ini mencatat seluruh kebutuhan bisnis/teknis yang belum dirinci secara eksplisit di dalam spesifikasi awal, lengkap dengan **Implementasi Default Terkonfigurasi** yang disiapkan agar pengembangan tidak terhambat dan dapat diubah sewaktu-waktu melalui pengaturan aplikasi/environment tanpa merombak arsitektur.

---

## Daftar Pertanyaan Terbuka

### OQ-01 — Kelengkapan Dokumen PRD Tambahan
- **Pertanyaan**: Apakah terdapat dokumen PRD terpisah (mis. file PDF/Word/Markdown lampiran) yang ingin disertakan, ataukah rincian pada Master Prompt sudah mencakup keseluruhan spesifikasi PRD yang dimaksud?
- **Implementasi Sementara**: Seluruh modul (A–O), 9 role, 12 aturan bisnis wajib, integrasi, keamanan, dan tahapan pada Master Prompt dijadikan sumber kebenaran utama (*Single Source of Truth*).

### OQ-02 — Skema Paket Langganan SaaS, Masa Trial, & Perilaku Kedaluwarsa Cabang
- **Pertanyaan**: Berapa durasi masa *free trial* default untuk bengkel baru, daftar nama/harga paket langganan awal, serta apakah cabang yang masa langganannya habis langsung diblokir penuh atau diberikan *grace period* mode baca (*read-only*)?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Masa trial default dapat diatur di `config/bms.php` & tabel `subscription_plans` (default awal seeder: **14 hari**, 3 paket contoh: *Starter 1 Cabang*, *Pro Multi-Cabang*, *Enterprise*).
  - Jika langganan cabang berakhir (`expired`), pembuatan transaksi baru diblokir tetapi Owner/Admin tetap diberikan akses *read-only* terhadap riwayat invoice/laporan demi kepatuhan hukum & pajak, hingga diaktifkan kembali oleh Super Admin Platform.

### OQ-03 — Kebijakan Pembatalan Booking, Reschedule, & Pengembalian DP (Refund vs Hangus)
- **Pertanyaan**: Berapa batas waktu minimal sebelum jadwal servis bagi pelanggan untuk mengubah jadwal atau membatalkan booking dengan pengembalian DP penuh, dan dalam kondisi apa DP dinyatakan hangus (*forfeited*)?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Disediakan pengaturan per cabang/tenant (`min_reschedule_hours_before = 24`, `max_reschedule_count = 2`, `dp_refundable_before_hours = 24`).
  - Pengembalian dana DP tidak diproses otomatis tanpa pengawasan, melainkan melalui alur persetujuan Manager/Kasir pada modul `refunds` dengan alasan tercatat.

### OQ-04 — Metode Perhitungan HPP Suku Cadang (Laporan Laba Kotor Suku Cadang)
- **Pertanyaan**: Metode valuasi harga pokok suku cadang apa yang diinginkan bengkel ketika harga beli PO berubah-ubah antar batch pembelian: **Rata-Rata Tertimbang Bergerak (*Moving Weighted Average*) per Cabang**, **FIFO**, atau **Harga Beli Terakhir (*Last Purchase Price*)**?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Menggunakan **Moving Weighted Average Cost per Cabang** (`branch_stocks.average_cost`) yang diperbarui otomatis setiap Penerimaan Barang PO, serta dibekukan ke `unit_cost_snapshot` pada `work_order_items` dan `invoice_items` saat barang digunakan. Strategi kalkulasi dibungkus dalam `CostingStrategyInterface` sehingga mudah diganti jika dibutuhkan.

### OQ-05 — Perlakuan Pajak (PPN) & Urutan Perhitungan Diskon
- **Pertanyaan**: Berapa tarif pajak default (mis. PPN 11%, PPN 12% skema DPP Nilai Lain, atau 0% untuk bengkel Non-PKP), dan apakah pajak dihitung dari nominal setelah dikurangi diskon?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Tarif pajak dan status PKP dapat dikonfigurasi secara mandiri oleh tiap bengkel pada `tenants.tax_percentage` (default `11.00%`, dapat diubah menjadi `0%` atau nilai lain kapan saja) serta penanda `is_taxable` per jasa/suku cadang.
  - Rumus baku: `Dasar Pengenaan Pajak = Subtotal - Diskon`, lalu `Pajak = Dasar Pengenaan Pajak × Tarif Pajak`.

### OQ-06 — Perilaku Pengerjaan Saat Revisi Estimasi Tambahan Menunggu Persetujuan
- **Pertanyaan**: Apabila Estimasi v1 sudah disetujui dan mekanik sedang bekerja, lalu ditemukan pekerjaan tambahan yang menaikkan biaya (Estimasi v2 menunggu persetujuan): apakah mekanik masih boleh menyelesaikan item dari v1 yang sudah disetujui, atau seluruh pengerjaan WO dihentikan sementara?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Status WO beralih ke `Menunggu Persetujuan` (`waiting_approval`) sebagai pengaman utama sesuai Aturan Bisnis #1 & #2; item tambahan v2 dikunci penuh (`approval_status = pending_approval`, tidak mereservasi stok dan tidak bisa diselesaikan). Pengaturan kebijakan tenant `allow_approved_items_continue_during_revision` disediakan (default: `false` / jeda aman hingga pelanggan menyetujui atau menolak item tambahan v2).

### OQ-07 — Provider Payment Gateway Produksi & Skema Direct Settlement
- **Pertanyaan**: Provider Payment Gateway mana yang akan digunakan pertama kali di produksi (Midtrans, Xendit, Duitku, DOKU, atau lainnya) untuk pencairan dana langsung ke rekening masing-masing bengkel?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Dibangun di atas `PaymentGatewayAdapterInterface` dengan penyimpanan kredensial terenkripsi per bengkel (`tenant_payment_gateways`). Pada MVP disediakan `MockPaymentGatewayAdapter` yang berfungsi penuh menyimulasikan halaman bayar, status `pending/success/failed/expired`, webhook bertanda tangan HMAC, idempotensi, dan refund, serta kerangka siap sambung untuk Midtrans/Xendit.

### OQ-08 — Spesifikasi Kontrak Aktual API Aplikasi Manajemen Kendaraan Eksisting & SSO OAuth2/OIDC
- **Pertanyaan**: Bagaimana dokumentasi endpoint aktual, skema autentikasi (URL issuer OAuth 2.0 / OpenID Connect, grant type, & scope), serta struktur JSON dari Aplikasi Manajemen Kendaraan yang sudah ada?
- **Implementasi Sementara pada Phase 1 (Mudah Dikonfigurasi)**:
  - Sesuai instruksi PRD, sistem **tidak mengarang struktur API proprietary** dan **tidak membuat SSO palsu**.
  - Telah disiapkan `VehicleIntegrationInterface`, `VehicleIntegrationService`, `MockVehicleProvider` (aktif untuk pengujian), `HttpVehicleApiClient`, pencatatan `integration_events`, dan `RetryVehicleIntegrationEventJob`, dengan parameter OAuth 2.0 / OIDC terpusat di `config/bms.php`.

### OQ-09 — Kanal Pengiriman Kode OTP Tautan Persetujuan Sementara
- **Pertanyaan**: Untuk fitur *Secure Temporary Approval Links dengan OTP*, kanal pengiriman kode OTP mana yang digunakan pada tahap awal (Email SMTP resmi bengkel, WhatsApp manual oleh SA, atau SMS/WhatsApp Business API berbayar)?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Sistem mendukung pengiriman OTP melalui **Email** (Laravel Mail) sekaligus menampilkan instruksi pengiriman via **Tombol WhatsApp Manual** bagi Service Advisor bila pelanggan tidak memiliki email, serta menyediakan `OtpChannelInterface` agar SMS/WhatsApp Gateway otomatis dapat langsung dihubungkan pada tahap berikutnya.

### OQ-10 — Format Penomoran Dokumen Transaksi (`Booking`, `WO`, `Estimasi`, `PO`, `Transfer`, `Invoice`)
- **Pertanyaan**: Apakah bengkel memiliki standar format penomoran khusus (mis. reset per bulan atau per tahun)?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - Menggunakan pola terkonfigurasi `{PREFIX}-{BRANCH_CODE}-{YYYYMM}-{SEQ4}` pada `DocumentSequenceService` dengan penguncian baris atomik (`SELECT ... FOR UPDATE`) dan awalan kustom per cabang (`branches.wo_prefix`, `branches.invoice_prefix`).

### OQ-11 — Jam Operasional Slot Default Cabang pada Booking (`PHASE 2A`)
- **Pertanyaan**: Apakah setiap cabang membutuhkan jadwal jam buka/istirahat berbeda per hari dalam seminggu (Senin–Minggu), atau slot jam kerja standar per jam sudah mencukupi untuk MVP?
- **Implementasi Sementara (Mudah Dikonfigurasi)**:
  - `BookingService` menyediakan jam slot standar (`08:00–11:00` dan `13:00–16:00`) dengan kapasitas mengikuti `branches.slot_capacity_per_hour` serta kolom `branches.operating_hours` (JSON) yang siap dikustomisasi per hari kerja cabang.
