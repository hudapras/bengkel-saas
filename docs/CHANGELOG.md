# Changelog — Bengkel Management System

Seluruh perubahan penting pada proyek **Bengkel Management System** didokumentasikan dalam berkas ini mengikuti tahapan pengembangan resmi (Phase 0 s.d. Phase 6).

---

## [1.7.0 - Phase 2G, Phase 2H & Phase 3 Pilot Implementation] — 2026-11-29

### Ditambahkan (Phase 2G — Penutupan Integrasi & Webhook Sandbox)
- **Outbox Riwayat Servis Otomatis (`integration_outboxes`)**: Saat Work Order berstatus `completed`, `WorkOrderStateMachine` otomatis mencatat payload riwayat servis lengkap secara idempoten dan mengirimkannya via `VehicleIntegrationService` secara *non-blocking* (gangguan API eksternal tidak pernah menggagalkan penyelesaian WO), didukung `DispatchServiceHistoryOutboxJob`, command terjadwal `integrations:process-outbox`, dan halaman **Monitoring Integrasi** (`/integrations`).
- **Payment Gateway Sandbox Checkout & Inbound Webhook HMAC-SHA256**: Pembuatan sesi pembayaran DP online tanpa mengekspos secret key ke frontend, endpoint publik `POST /api/v1/webhooks/payment-gateway/sandbox` dengan verifikasi HMAC-SHA256 (`401` bila tidak sah), deduplikasi idempoten (`payment_webhook_logs`), dan penanganan pembayaran terlambat pasca-pembatalan slot.

### Ditambahkan (Phase 2H — Manajemen Pembelian Suku Cadang & Penutupan 100% Phase 2)
- **Purchasing Management (`suppliers`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`)**: `PurchasingService`, REST API `/api/v1`, serta antarmuka iOS Liquid Glass `/purchasing` untuk pengelolaan pemasok, penerbitan PO, dan penerimaan barang (GRN penuh maupun bertahap) yang secara atomik menambah stok cabang (`purchase_receipt`) dan memperbarui HPP rata-rata tertimbang.
- **Penutupan Resmi Phase 2 (`30/30 PASS`)**: Seluruh 19 langkah alur operasional E2E dan 30 kriteria penerimaan Phase 2 kini lulus penuh tanpa item tertunda.

### Ditambahkan (Phase 3 — Pilot Readiness, Data Migration, UAT & Reconciliation)
- **Mesin Migrasi Data & Saldo Stok Awal (`PilotMigrationService` + `pilot_migration_batches`)**: Command `pilot:migrate` (`--dry-run` & `--commit`) dan `pilot:rollback-migration` dengan pembersihan data (deteksi telepon/plat/VIN/SKU ganda tanpa penggabungan paksa, penolakan stok negatif/tanpa cabang), penguncian SHA-256 anti-impor ganda, serta pencatatan saldo awal khusus sebagai `opening_balance`.
- **Mesin Rekonsiliasi Stok, Invoice & Audit Kesiapan (`PilotReconciliationService`)**: Command `pilot:reconcile` dan `pilot:readiness-audit` untuk mencocokkan mutasi kartu stok terhadap saldo sistem cabang dan memverifikasi 4 persamaan akuntansi seluruh invoice aktif tanpa memodifikasi data historis.
- **11 Dokumen Deliverable Resmi Phase 3 Pilot**: `PHASE_3_READINESS_AUDIT.md`, `PHASE_3_PILOT_PLAN.md`, `PHASE_3_DATA_MAPPING.md`, `PHASE_3_MIGRATION_GUIDE.md`, `PHASE_3_MIGRATION_REPORT_TEMPLATE.md`, `PHASE_3_TRAINING_GUIDE.md`, `PHASE_3_UAT_CHECKLIST.md`, `PHASE_3_STOCK_RECONCILIATION.md`, `PHASE_3_INVOICE_RECONCILIATION.md`, `PHASE_3_ROLLBACK_PLAN.md`, dan `PHASE_3_PILOT_SIGNOFF.md`.

---

## [1.6.0 - Phase 2F: Aplikasi Mobile Flutter Mekanik Offline-First & Portal Pelanggan/Armada] — 2026-11-29

### Ditambahkan
- **Aplikasi Mobile Flutter (`mobile/`)**: Satu codebase modular (`core/`, `api/`, `auth/`, `models/`, `local_storage/`, `offline_queue/`, `features/mechanic/`, `features/customer_fleet/`) dengan desain **iOS Liquid Glass** berbahasa Indonesia serta komponen `IndonesianNumberField` + `IndonesianNumberInputFormatter` (pemisah ribuan titik & indikator besaran `rb`/`jt` anti-kelebihan nol).
- **Mode Mekanik Offline-First**: Daftar tugas mekanik, aksi cepat Mulai/Jeda/Selesai, lembar Checklist Teknis & Temuan Tambahan, persistensi antrean draft lokal (`MechanicOfflineQueue`), larangan mutasi stok/keuangan offline, dan sinkronisasi *batch* idempoten ke `/api/v1/mechanic-tasks/sync-batch` menggunakan `client_draft_uuid`.
- **Mode Pelanggan & PIC Armada**: Pantauan unit kendaraan & Work Order, pengajuan Booking Baru & pantauan DP, persetujuan/penolakan Estimasi servis langsung dari aplikasi mobile, rincian Invoice & Sisa Tagihan, serta Notifikasi.
- **Automated Flutter Testing**: Lulus bersih `flutter analyze` (`No issues found!`) dan `flutter test` (`4/4 passed`).

---

## [1.5.0 - Phase 2E: Quality Control, Serah Terima, Notifikasi WhatsApp, Armada & Laporan P0] — 2026-11-29

### Ditambahkan
- **Quality Control Gate & Serah Terima Kendaraan (`F-09`)**: Tabel `quality_controls` & `quality_control_items`, `QualityControlService` (siklus *rework* ke `in_progress` bila gagal; otomatis `ready_for_pickup` + notifikasi saat lulus), serta pencatatan Serah Terima (`recordHandover`) yang menegakkan gerbang pelunasan/tempo invoice, memperbarui odometer kendaraan, dan menyelesaikan WO (`completed`). Seluruh **12 Tab Pusat Kendali Work Order** kini 100% aktif.
- **Pusat Notifikasi & Tautan WhatsApp Dinamis (`F-12`)**: Tabel `notifications` (`WorkshopNotification`) & `NotificationService` untuk 6 momen operasional dengan pembangkit tautan `https://wa.me/62...` otomatis.
- **Manajemen Perusahaan Armada & Otorisasi PIC (`F-11`)**: Tabel `fleet_users` (`pic_approver`, `viewer`, `driver`) dengan batas persetujuan personal `approval_limit`, limit kredit `credit_limit`, termin pembayaran, serta rekap tagihan per unit & konsolidasi armada.
- **7 Laporan Operasional & Keuangan P0 + Ekspor CSV (`F-13`)**: `ReportingService` terisolasi per tenant & cabang yang memisahkan kewajiban titipan DP belum dialokasikan dari penjualan invoice sah, menghitung Laba Kotor Suku Cadang berbasis snapshot HPP, dan mendukung unduhan CSV kompatibel Excel.

---

## [1.4.0 - Phase 2D: Invoice, Alokasi DP Otomatis, Pembayaran Kasir, Tempo Manager & Void/Reissue] — 2026-11-29

### Ditambahkan
- **Invoice & Alokasi DP Otomatis (`F-10`)**: Tabel `invoices`, `invoice_items`, `payment_allocations`, `payments`, dan `payment_refunds` beserta `InvoiceService` yang menerbitkan tagihan dari item WO sah, mengalokasikan DP booking secara otomatis, memblokir penghapusan fisik invoice, dan mendukung *Void & Reissue* dengan pemulihan alokasi DP otomatis.
- **Kasir Multi-Metode, Lebih Bayar, Refund & Kredit Tempo Manager**: Pencatatan pembayaran bertahap/lunas/lebih bayar dengan `Idempotency-Key`, pengembalian kelebihan bayar, persetujuan kredit tempo khusus Manager/Owner, serta halaman cetak Invoice A4 dan Struk Kasir Termal 80mm.

---

## [1.3.0 - Phase 2C: Master Suku Cadang, Inventori Cabang, Reservasi, Opname & Transfer Cabang] — 2026-11-29

### Ditambahkan
- **Master Suku Cadang & Inventori Cabang (`F-08`)**: 9 tabel baru (`sparepart_categories`, `spareparts`, `branch_inventories`, `stock_reservations`, `stock_movements`, `stock_opnames`, `stock_opname_items`, `stock_transfers`, `stock_transfer_items`) dengan konstrain MySQL `CHECK (qty_on_hand >= 0 AND qty_reserved >= 0 AND qty_on_hand >= qty_reserved)` serta *immutable ledger* `StockMovement`.
- **Otomasi Reservasi, Konsumsi, Retur & Pelepasan Batal WO**: Integrasi otomatis `InventoryService` saat Estimasi disetujui (`EstimateApprovalService` -> `reservation`), pemotongan stok saat barang benar-benar dipakai (`wo_consumption`), retur WO (`wo_return`), serta pelepasan otomatis seluruh reservasi aktif saat WO dibatalkan (`WorkOrderStateMachine` -> `reservation_release`).
- **Stock Opname Berpersetujuan Manager & Transfer Cabang 2 Tahap**: `StockOpnameService` dengan pemisahan wewenang penghitung vs penyetuju Manager, serta `StockTransferService` yang menahan barang dalam perjalanan (`in_transit`) hingga dikonfirmasi cabang tujuan (`received`).
- **REST API `/api/v1`, UI Web iOS Liquid Glass & Pengujian**: 18 endpoint REST API baru, halaman Pusat Inventori `/inventory`, aktivasi penuh tab `Sparepart` pada Work Order dengan `<x-ui.number-input>` standar Indonesia, serta suite `InventoryReservationAndNegativeStockTest` dan `StockOpnameAndInterBranchTransferTest`.

---

## [1.2.1 - UI/UX iOS Liquid Glass & Standarisasi Input Angka/Nominal Indonesia] — 2026-11-29

### Diperbarui & Ditambahkan
- **Tema Antarmuka iOS Liquid Glass**: Pembaruan menyeluruh `resources/css/app.css`, sidebar, topbar, modal sheet, kartu KPI, badge, halaman login, halaman persetujuan publik OTP, dan 12-tab *Segmented Control Bar* Work Order menggunakan lapisan kaca buram translusen (*frosted backdrop blur*), *specular rim highlight*, dan latar *ambient aurora mesh*.
- **Standarisasi Input Nominal & Angka Indonesia Anti-Kelebihan Nol**:
  - Komponen reusable `<x-ui.number-input>` + Alpine `bmsNumberInput` (`resources/js/app.js`) dengan pemisah ribuan titik otomatis (`150.000`), desimal koma Indonesia (`11,5`), pemangkasan ekor `.00` dari kolom desimal database, seleksi otomatis angka `0` saat fokus, serta indikator besaran langsung (`150 rb`, `1,25 jt`).
  - Middleware backend `NormalizeIndonesianNumbers` untuk menormalisasi input string berformat Indonesia (`Rp 250.000`, `1,5`) secara presisi pada rute Web.
  - Penggantian seluruh `<input type="number">` di seluruh halaman Blade aplikasi menjadi `<x-ui.number-input>` beserta kolom `Qty` eksplisit pada Work Order.

---

## [1.2.0 - Phase 2B: Estimation Versioning, Multi-Channel OTP Approval & Mechanic Execution] — 2026-11-28

### Ditambahkan
- **Estimation & Immutable Versioning (`F-06`)**: Tabel `estimates`, `estimate_versions`, dan `estimate_items` beserta `EstimateService` untuk menyusun `V1` dan revisi `V2, V3...` tanpa menghapus versi lama, serta penguncian otomatis status Work Order ke `Menunggu Persetujuan` saat terdapat pekerjaan tambahan atau kenaikan biaya.
- **Multi-Channel Approval & Secure OTP Link**: Tabel `estimate_approval_tokens` (SHA-256 token + hashed 6-digit OTP, proteksi *brute-force* 5x percobaan, masa kedaluwarsa, *single-use*) dan `estimate_approvals`, mendukung Portal Pelanggan, Portal PIC Fleet Manager (menolak pengemudi biasa & memvalidasi `approval_limit_amount`), Halaman Publik OTP `/approval/{token}`, serta Konfirmasi Manual SA.
- **Mechanic Assignment, Work Logs & Offline Sync Backend (`F-07`)**: Tabel `mechanic_assignments` dan `mechanic_work_logs` dengan pembatasan akses mekanik khusus WO penugasan, penyembunyian harga finansial pada tampilan mekanik, pencatatan mulai/jeda/lanjut/selesai, unggah foto teknis privat, alur konversi temuan tambahan ke revisi estimasi, dan endpoint `POST /api/v1/mechanic-tasks/sync-batch` idempoten (`client_draft_uuid`).
- **UI Web, REST API & Pengujian Phase 2B**: 17 endpoint REST API `/api/v1` baru, aktivasi penuh tab `Estimasi`, `Approval`, dan `Mekanik` pada Pusat Kendali Work Order, Papan Tugas Mekanik (`/mechanic-tasks`), serta suite pengujian `EstimateVersioningAndOtpApprovalTest` dan `MechanicAssignmentAndWorkLogTest`.

---

## [1.1.1 - Full End-to-End Audit Phase 2 (Tahap Phase 2A)] — 2026-11-28

### Diperbaiki
- **`FAIL-01` (`BookingDpService`)**: Mengembalikan status booking `confirmed` bermode DP wajib ke `waiting_dp` apabila refund DP dilakukan sebelum check-in sehingga saldo bersih kurang dari kewajiban DP.
- **`FAIL-02` (`BookingDpService`)**: Menangani persetujuan bukti transfer terlambat setelah booking dibatalkan/kedaluwarsa dengan mencatat `overpayment_amount` dan log `booking_payment.late_after_slot_release` tanpa mengaktifkan ulang slot yang telah dilepas.
- **`FAIL-03` (`BookingService`, `VehicleCheckinService`, `WorkOrderService`)**: Menambahkan validasi pencocokan kepemilikan `vehicle.customer_id === customer.id` pada pembuatan Booking, Check-in, dan Work Order.
- **`FAIL-04` (`WorkOrderService`)**: Menolak `discount_amount` yang melebihi `qty * unit_price` pada item WO serta memvalidasi dan menyinkronkan status booking saat pembuatan WO langsung dengan `booking_id`.
- **`FAIL-05` (`VehicleIntegrationService`)**: Menaikkan penghitung `attempts` secara konsisten saat `retryEvent()` gagal ulang hingga bertransisi ke status `failed` pada batas `max_attempts`.
- **`FAIL-06` (`BookingDpService`)**: Menolak penggunaan ulang `Idempotency-Key` yang sama pada transaksi booking yang berbeda (`422`).

### Ditambahkan (Pengujian & Laporan Audit)
- Suite simulasi audit multi-tenant & multi-cabang `tests/Feature/Audit/Phase2EndToEndAuditTest.php` (**total suite kini `26 passed, 0 failed, 321 assertions`**) serta laporan audit lengkap pada `docs/PHASE_2_REPORT.md`.

---

## [1.1.0 - Phase 2A: Booking, DP Manual, Check-in & Work Order Core] — 2026-11-28

### Ditambahkan
- **Validasi & Penguatan Fondasi Phase 1**: Penyesuaian `BranchScope` untuk mendukung portal pelanggan lintas cabang dalam satu tenant serta penambahan 15 permission operasional baru pada `RbacCatalog`.
- **Booking & Slot Concurrency Control**: Tabel `booking_slots`, `bookings`, `booking_services`, `booking_status_histories` dengan `SELECT ... FOR UPDATE` anti-*double booking*, dukungan *Walk-in* cepat tanpa kendaraan terdaftar sebelumnya, *reschedule*, pembatalan, dan command terjadwal `bookings:expire-overdue-dp`.
- **DP Booking Policy & Manual Payment Verification**: Tabel `tenant_dp_settings`, `booking_payments`, `booking_payment_refunds`, pencatatan DP tunai & unggah bukti transfer manual privat (`waiting_verification`), verifikasi Kasir/Owner, proteksi anti-pelepasan slot selama menunggu verifikasi, `Idempotency-Key`, refund DP, serta kontrak `PaymentGatewayInterface` + `SandboxPaymentGatewayProvider`.
- **Vehicle Check-in & Inspection Snapshot**: Tabel `vehicle_checkins`, `checkin_inspections`, `checkin_inspection_items`, `checkin_photos`, dan `odometer_readings` dengan snapshot checklist jenis kendaraan, unggah foto multi-sudut privat, dan deteksi anomali penurunan odometer.
- **Work Order Core & State Machine**: Tabel `work_orders`, `work_order_items` (harga snapshot), `work_order_status_histories`, `work_order_attachments`, pencegahan konversi booking ganda, `WorkOrderStateMachine` (9 status resmi PRD), Pusat Kendali Service Advisor 12 Tab, Dashboard Operasional Real-Time, dan 22 endpoint REST API `/api/v1` baru.
- **Pengujian & Dokumentasi Phase 2**: 3 test suite baru (`BookingSlotAndDpTest`, `CheckinAndWorkOrderFlowTest`, `OperationalIsolationAndWebTest`) dengan total keseluruhan **`25 passed, 265 assertions`** beserta berkas dokumentasi `docs/PHASE_2_*.md`.

---

## [1.0.0 - Phase 1: Foundation SaaS] — 2026-11-28

### Ditambahkan
- **Project & Stack Foundation**: Laravel `13.44.1`, Laravel Sanctum `4.5.0`, konfigurasi MySQL (`bengkel_saas` & `bengkel_saas_test`), Tailwind CSS `v4`, Alpine.js `v3`, dan build produksi Vite `v8.4`.
- **Multi-Tenant & Multi-Branch Isolation Engine**:
  - `TenantContext`, `TenantScope` (*fail-closed*), `BelongsToTenant`, `BranchScope`, `BelongsToBranch`, `TenantRule`, dan `TenantIsolationViolationException`.
  - Middleware `ResolveTenantContext` (diprioritaskan sebelum `SubstituteBindings`), `EnsurePlatformAdmin`, `EnsureTenantUser`, `EnsureSubscriptionWritable`, dan `CheckPermission`.
  - `TenantStorageService` untuk penyimpanan berkas privat (`storage/app/private/tenants/{uuid}/...`) dan ekspor CSV terisolasi per tenant.
- **Authentication, User Management & Invitations**:
  - Login/Logout Web & REST API, Forgot/Reset Password, Change Password, penugasan multi-cabang (`branch_user`), penonaktifan pengguna aman, serta undangan pengguna bertautan token SHA-256 bermasa berlaku (`user_invitations`).
- **Role-Based Access Control (9 Role + Granular Permissions)**:
  - Pemisahan ketat `scope = platform` (`Super Admin`) dan `scope = tenant` (`Owner`, `Manager`, `Service Advisor`, `Mekanik`, `Petugas Gudang`, `Kasir`, `Pelanggan`, `Fleet Manager`) beserta dukungan role kustom per bengkel.
- **Master Pelanggan, Kendaraan & Pengaturan Jenis Kendaraan**:
  - CRUD Pelanggan (`individual` & `company` dengan fondasi `fleet_companies`), CRUD Kendaraan (`plate_number`, `vin`, deteksi duplikasi dalam tenant, pelestarian riwayat kepemilikan `customer_vehicle_histories`, dan penanda verifikasi otomatis bila nilai odometer turun).
  - Pengaturan Jenis Kendaraan (`Mobil`, `Motor`, `Truk`) per tenant pada `tenant_vehicle_types` serta katalog jasa awal pada `vehicle_services`.
- **Vehicle Application Integration Foundation**:
  - `VehicleIntegrationInterface`, `VehicleIntegrationService`, `MockVehicleProvider`, `HttpVehicleApiClient`, pencatatan `integration_events`, dan `RetryVehicleIntegrationEventJob`.
- **Subscription Foundation & Immutable Audit Log**:
  - Tabel `subscription_plans`, `subscriptions`, dan `subscription_branch_items`, aktivasi manual Super Admin, pembatasan mutasi saat masa berlaku habis (mode baca & ekspor historis tetap aktif), serta `AuditLog` yang memblokir update/delete.
- **UI/UX SaaS Bahasa Indonesia & REST API `/api/v1`**:
  - Panel Super Admin Platform, Dashboard Role-Aware Tenant, Portal Pelanggan/Armada, dan 29+ endpoint REST API `/api/v1`.
- **Automated Testing Suite**:
  - 5 berkas pengujian (`19 tests`, `165 assertions`, lulus 100% di MySQL) mencakup uji keamanan lintas-tenant menggunakan 2 tenant berbeda.

---

## [0.1.0 - Phase 0: Project Analysis & Architecture] — 2026-11-28

### Ditambahkan
- Pemeriksaan workspace dan verifikasi toolchain lokal.
- Penyusunan awal `README.md`, `docs/ARCHITECTURE.md`, `docs/ERD.md`, `docs/DATABASE.md`, `docs/API.md`, `docs/DEVELOPMENT_ROADMAP.md`, dan `docs/OPEN_QUESTIONS.md`.
