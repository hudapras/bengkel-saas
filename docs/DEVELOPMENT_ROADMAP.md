# Roadmap Pengembangan Bertahap — Bengkel Management System

Dokumen ini menetapkan rencana eksekusi terukur dari **Phase 0 hingga Phase 6**, mencakup daftar modul, deliverables wajib, pemetaan prioritas **P0 (Kritis Operasional)** dan **P1 (Lanjutan Penting)**, serta kriteria kelulusan pengujian otomatis (*Quality Gate*) sebelum berpindah antar-fase.

---

## Ringkasan Fase & Gerbang Kualitas (Quality Gates)

```mermaid
flowchart LR
    P0["PHASE 0<br/>Analisis, Arsitektur,<br/>ERD & Roadmap"] --> P1["PHASE 1<br/>Foundation, Auth, RBAC,<br/>Multi-Tenant & Audit"]
    P1 --> P2["PHASE 2<br/>Operational MVP (P0)<br/>Booking s.d. Invoice"]
    P2 --> P3["PHASE 3<br/>Advanced Ops & P1<br/>Purchasing, Multi-Branch,<br/>Fleet, PG & Laporan"]
    P3 --> P4["PHASE 4<br/>Flutter Mobile App<br/>Mekanik (Offline),<br/>Pelanggan & Fleet"]
    P4 --> P5["PHASE 5<br/>Integrasi Aplikasi<br/>Kendaraan & Webhook"]
    P5 --> P6["PHASE 6<br/>Hardening, QA Penuh,<br/>Performa & Deployment"]
```

---

## Rincian Tahapan Implementasi

### PHASE 0 — PROJECT ANALYSIS *(Selesai)*
- **Cakupan**:
  - Pemeriksaan workspace `c:\laragon\www\bengkl-new` dan kesiapan toolchain lokal.
  - Penyusunan arsitektur Multi-Tenant & Multi-Branch SaaS (`docs/ARCHITECTURE.md`), ERD (`docs/ERD.md`), kamus skema (`docs/DATABASE.md`), kontrak API (`docs/API.md`), roadmap, dan pertanyaan terbuka.

---

### PHASE 1 — FOUNDATION *(Selesai & Lulus Seluruh Pengujian)*
- **Cakupan Fitur**:
  - Inisialisasi proyek **Laravel 13**, konfigurasi **MySQL 8.4**, Tailwind CSS, Alpine.js, dan komponen UI Blade reusable berbahasa Indonesia.
  - Autentikasi Web (Login, Logout, Lupa Password, Profil, Persetujuan UU PDP) & Laravel Sanctum API.
  - Manajemen Platform & Tenant: Registrasi bengkel, profil bengkel, masa trial, paket langganan dasar.
  - Manajemen Cabang dasar & pemilih cabang aktif (*Branch Switcher*).
  - Implementasi **9 Role & Granular Permissions** yang dapat dikonfigurasi per bengkel + Manajemen Pengguna & Undangan Pengguna.
  - Infrastruktur `BelongsToTenant`, `BelongsToBranch`, `TenantRule`, penyimpanan file privat tenant, serta pencatatan **Audit Log** otomatis.
  - Migrasi database inti + Seeder lengkap (Super Admin, Demo 2 Bengkel terpisah dengan multi-cabang untuk pembuktian isolasi).
  - Dashboard dasar sesuai masing-masing role.
- **Deliverables**: Source code fondasi, migrasi inti, seeder, endpoint auth, UI layout & manajemen akses, test otomatis isolasi tenant.
- **Gerbang Pengujian Wajib (Wajib Lulus 100% Sebelum Phase 2)**:
  - `TenantIsolationTest`: Pengguna Bengkel A gagal membaca, mengubah, menghapus, maupun memvalidasi ID milik Bengkel B pada seluruh endpoint Web & API.
  - `BranchAccessTest`: Staf Cabang 1 tidak dapat mengakses data Cabang 2, sedangkan Owner dapat mengakses keduanya.
  - `RbacPermissionTest`: Setiap dari 9 role hanya dapat mengakses rute dan aksi sesuai hak aksesnya.
  - `AuditLogTest`: Login, perubahan user/role, dan aksi sensitif tercatat secara immutable di `audit_logs`.

---

### PHASE 2 — OPERATIONAL MVP (Seluruh Alur Inti P0 End-to-End)
- **Cakupan Fitur**:
  - **Pelanggan & Kendaraan**: CRUD pelanggan & kendaraan (Mobil, Motor, Truk), pencarian cepat berdasarkan Plat Nomor, VIN, atau No. Telepon (< 2 detik), katalog jasa servis, dan riwayat servis kendaraan.
  - **Booking Management**: Booking online/offline & walk-in, kapasitas slot per jam cabang, ubah jadwal, pembatalan.
  - **Vehicle Check-in & Inspeksi**: Konversi booking/walk-in menjadi Work Order bernomor unik, pencatatan odometer & keluhan, checklist inspeksi terstruktur, unggah foto kendaraan privat, catatan Service Advisor.
  - **Work Order Management**: Papan kontrol & detail 9 status WO beserta riwayat perubahan status lengkap.
  - **Estimation & Approval**: Penyusunan estimasi jasa/part/biaya tambahan/diskon/pajak, versioning estimasi (`v1`, `v2`, dst.), persetujuan via portal & **Tautan Sementara Berpengaman OTP**, penguncian pengerjaan sebelum disetujui.
  - **Mechanic Management**: Penugasan mekanik, daftar tugas khusus mekanik, pencatatan waktu mulai/jeda/selesai, catatan & foto pekerjaan, permintaan suku cadang.
  - **Sparepart & Inventory Core**: Master kategori & suku cadang (SKU, Barcode, harga beli/jual, stok minimum), reservasi stok otomatis saat estimasi disetujui, pengeluaran barang ke WO, pelepasan reservasi saat WO batal, stock opname, larangan stok negatif.
  - **Invoice & Payment Core**: Penerbitan invoice dari WO, diskon & pajak terkonfigurasi, pembayaran tunai/transfer/sebagian, pembayaran tempo dengan persetujuan Manager, larangan hapus invoice terbit (`Void & Reissue` dengan alasan), cetak Invoice A4 & Struk termal, serah terima kendaraan (`Selesai`).
  - **Notification MVP**: Pencatatan notifikasi 6 momen utama + tombol kirim **WhatsApp Manual** dengan template pesan dinamis berbahasa Indonesia dan tautan `wa.me` siap klik.
- **Gerbang Pengujian Wajib**:
  - Pengujian otomatis untuk **Aturan Bisnis Wajib #1 s.d. #11** (lihat matriks di Bagian 3 dokumen ini).

---

### PHASE 3 — ADVANCED OPERATIONS & P1 MODULES
- **Cakupan Fitur**:
  - **Purchasing Management (Prioritas P1)**: Master pemasok, Purchase Order (PO), Penerimaan Barang (GRN penuh/bertahap) yang menambah stok & memperbarui HPP, riwayat pembelian, dan peringatan stok minimum terintegrasi.
  - **Multi-Branch Lanjutan & Transfer Stok**: Transfer stok antar cabang dengan alur wajib konfirmasi cabang penerima (Aturan Bisnis #12), pemisahan penomoran & stok per cabang, tampilan gabungan khusus Owner.
  - **Fleet Management (Armada Perusahaan)**: Profil perusahaan armada, banyak kendaraan & pengguna, otorisasi persetujuan khusus PIC Penanggung Jawab (menolak persetujuan oleh pengemudi biasa), tagihan per WO & manajemen piutang armada.
  - **Subscription Management Penuh**: Aktivasi langganan manual oleh Super Admin Platform, manajemen masa trial, pengendalian status langganan per cabang.
  - **DP Booking & Payment Gateway Adapter**: Pengaturan DP per cabang, pembayaran DP online menggunakan `PaymentGatewayAdapterInterface` (`MockPaymentGatewayAdapter` + verifikasi webhook HMAC + idempotensi + refund), pencatatan DP sebagai uang muka dan alokasi otomatis ke Invoice (Aturan Bisnis #9).
  - **Reporting & Dashboard Analitik Lengkap**: 9 KPI Dashboard operasional & keuangan + 9 Laporan lengkap (**termasuk Laporan Laba Kotor Suku Cadang — tanpa mengklaim sebagai Laba Bersih**), filter periode & cabang, serta ekspor **Excel (`.xlsx`)** dan **PDF (`.pdf`)** terisolasi per tenant.
- **Gerbang Pengujian Wajib**:
  - Pengujian otomatis Aturan Bisnis #9 (Akuntansi DP), #12 (Konfirmasi Transfer Cabang), otorisasi PIC Fleet, idempotensi webhook pembayaran, dan keamanan isolasi ekspor laporan.

---

### PHASE 4 — MOBILE APPLICATION (Flutter Android & iOS — `mobile/`)
- **Cakupan Fitur**:
  - Fondasi arsitektur Flutter (Riverpod, Dio Sanctum Interceptor, GoRouter, tema SaaS bersih berbahasa Indonesia).
  - **Aplikasi Mekanik (Prioritas Utama Mobile + Offline Draft)**: Login, Dashboard Mekanik, Daftar Tugas, Detail WO, Timer Mulai/Selesai, Checklist Inspeksi, Kamera Foto Pekerjaan, Catatan Pekerjaan, Permintaan Suku Cadang, serta penyimpanan **Draft Lokal SQLite (Drift)** dengan sinkronisasi otomatis saat sinyal kembali stabil.
  - **Aplikasi Pelanggan**: Daftar kendaraan & riwayat servis, pembuatan booking & pembayaran DP, pelacakan status WO real-time, persetujuan/penolakan estimasi, daftar invoice.
  - **Aplikasi Fleet Manager**: Pantauan armada perusahaan, persetujuan estimasi khusus PIC, dan pantauan tagihan WO.
- **Gerbang Pengujian Wajib**:
  - Widget/Unit test Flutter (`flutter test`), uji integrasi sinkronisasi offline draft bebas duplikasi (`sync-batch`), dan uji pembatasan akses antar-role di API mobile.

---

### PHASE 5 — INTEGRATION (Aplikasi Manajemen Kendaraan Eksternal)
- **Cakupan Fitur**:
  - Implementasi penuh `VehiclePlatformAdapterInterface`, klien OAuth 2.0 / OIDC siap konfigurasi per bengkel, dan `MockVehiclePlatformAdapter` + endpoint Mock API simulasi.
  - Alur pencarian kendaraan eksternal, pengambilan data pemilik, registrasi kendaraan baru, sinkronisasi odometer, sinkronisasi status servis, dan riwayat servis menggunakan ID kendaraan permanen (`external_vehicle_id`).
  - Pengiriman & penerimaan event asinkron melalui Queue & Webhook (`integration_events` dengan `event_uuid` unik/idempoten).
  - Mekanisme *automatic retry* (*exponential backoff*), penyimpanan data terakhir lokal (*offline fallback* jika aplikasi kendaraan tidak tersedia), sakelar aktif/nonaktif integrasi per bengkel, dan halaman **Monitoring Integrasi & Failed Jobs** di Admin.
- **Gerbang Pengujian Wajib**:
  - Test idempotensi event ganda, test *fallback* otomatis saat API kendaraan timeout/503, dan test *retry* antrean.

---

### PHASE 6 — TESTING, SECURITY HARDENING & DEPLOYMENT
- **Cakupan Fitur**:
  - Audit menyeluruh **Unit, Feature, API, Security, & Tenant Isolation Testing**.
  - Pengujian beban & optimasi query untuk memvalidasi target performa **P95 < 2 detik** pada pencarian dan pembukaan halaman.
  - Audit kepatuhan **UU PDP (UU No. 27 Tahun 2022)**: persetujuan privasi, masking PII pada log, keamanan tautan OTP, penghapusan/anonimisasi terkendali.
  - Konfigurasi jadwal backup harian otomatis, health-check endpoint untuk target availability **99,5%**, dokumentasi deployment produksi (Nginx/Supervisor/SSL/Queue/Cron), dan **Production Readiness Checklist**.

---

## Matriks Keterlacakan 12 Aturan Bisnis Wajib ke Pengujian Otomatis

| No | Aturan Bisnis Wajib (Bagian 10 PRD) | Komponen Backend Penegak | Nama Test Otomatis Wajib | Fase |
| :-: | :--- | :--- | :--- | :-: |
| 1 | WO tidak dapat masuk status `Dikerjakan` sebelum estimasi disetujui | `WorkOrderStateMachine`, `WorkOrderService` | `WorkOrderCannotStartWithoutApprovedEstimateTest` | Phase 2 |
| 2 | Perubahan harga / pekerjaan tambahan yang menaikkan total memerlukan persetujuan baru | `EstimateService::createRevision()` | `AdditionalWorkRequiresNewEstimateApprovalTest` | Phase 2 |
| 3 | Suku cadang direservasi setelah estimasi disetujui | `InventoryService::reserveForWorkOrder()` | `SparepartReservedUponEstimateApprovalTest` | Phase 2 |
| 4 | Stok berkurang ketika barang benar-benar digunakan | `InventoryService::issueReservedParts()` | `StockDeductedOnlyWhenConsumedTest` | Phase 2 |
| 5 | Stok yang direservasi dilepas jika WO dibatalkan | `InventoryService::releaseReservations()` | `ReservedStockReleasedOnWorkOrderCancelTest` | Phase 2 |
| 6 | Stok tidak boleh negatif | `branch_stocks` DB `CHECK` + Row Lock + `InventoryService` | `NegativeStockPreventionTest` | Phase 2 |
| 7 | Invoice tidak boleh dihapus setelah diterbitkan (koreksi via batal & terbit ulang) | `InvoicePolicy`, `Invoice::deleting`, `InvoiceService::voidAndReissue()` | `IssuedInvoiceImmutabilityAndVoidReissueTest` | Phase 2 |
| 8 | WO selesai setelah serah terima dan invoice lunas, atau tempo disetujui Manager | `WorkOrderStateMachine::canComplete()` | `WorkOrderCompletionRequiresSettlementOrManagerCreditTest` | Phase 2 |
| 9 | DP merupakan uang muka, bukan penjualan sebelum dialokasikan ke invoice | `BookingPaymentService`, `InvoiceService::allocateDp()`, `ReportingService` | `DownPaymentAccountingAndAllocationTest` | Phase 3 |
| 10 | Semua transaksi memiliki audit trail | `AuditableTrait`, `AuditLoggerService`, `audit_logs` | `ComprehensiveTransactionAuditTrailTest` | Phase 1–3 |
| 11 | Data antar-tenant harus benar-benar terisolasi (DB, API, File, Ekspor) | `TenantScope`, `TenantRule`, `TenantStorageService` | `CrossTenantIsolationSecuritySuiteTest` | Phase 1–6 |
| 12 | Transfer stok harus dikonfirmasi oleh cabang penerima | `StockTransferService::confirmReceipt()` | `InterBranchStockTransferRequiresReceiverConfirmationTest` | Phase 3 |
