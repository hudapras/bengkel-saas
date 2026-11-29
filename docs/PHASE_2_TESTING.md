# Dokumentasi Pengujian Otomatis & Audit E2E — PHASE 2 (`docs/PHASE_2_TESTING.md`)

Berkas pendamping rancangan lainnya tersedia per fokus domain:
- Inventori & Suku Cadang (Phase 2C): `docs/PHASE_2_INVENTORY.md`
- Aplikasi Mobile Flutter (Phase 2F): `docs/PHASE_2_MOBILE.md`
- Integrasi Riwayat Servis Kendaraan (Phase 2G): `docs/PHASE_2_INTEGRATION.md`

---

## Ringkasan Eksekusi Automated Test Suite

- **Runner**: PHPUnit `12.5` (Laravel `13.44.1`, PHP `8.5.11`) + Flutter Test (`Flutter 3.29.3`, Dart `3.7.2`)
- **Database Uji**: MySQL `bengkel_saas_test` (`RefreshDatabase`)
- **Hasil Terakhir**:
  - **Backend & Web Laravel**: **`36 passed, 0 failed (715 assertions)`**
  - **Mobile Flutter (`mobile/`)**: **`flutter analyze: No issues found!`** & **`flutter test: 4 passed, 0 failed`**

### Daftar Test Suite Phase 1 & Phase 2:
1. **Suite Fondasi Phase 1 (`19 tests`)**:
   - Autentikasi, undangan pengguna, RBAC 9 role, isolasi tenant & cabang dasar, CRUD pelanggan & kendaraan, langganan SaaS, integrasi kendaraan mock, dan immutability audit log.
2. **`Tests\Feature\Phase2A\BookingSlotAndDpTest` (`2 tests`)**:
   - Validasi kapasitas slot per jam cabang dan penolakan *double booking* melebihi kapasitas (`422`).
   - Registrasi cepat pelanggan & kendaraan baru melalui jalur *Walk-in*.
   - Pelepasan & pemindahan kuota slot pada aksi *Reschedule* dan *Cancel*.
   - Penegakan aturan **DP Wajib** (`waiting_dp` -> blokir konfirmasi sebelum bayar -> upload bukti transfer masuk `waiting_verification` -> proteksi anti-expired selama `waiting_verification` -> persetujuan Kasir mengubah ke `success` & `confirmed`), idempotensi, dan refund DP.
3. **`Tests\Feature\Phase2A\CheckinAndWorkOrderFlowTest` (`2 tests`)**:
   - Konversi Booking → Check-in → Work Order 1:1 beserta unggah foto privat multi-sudut.
   - Penolakan konversi satu Booking menjadi lebih dari satu Work Order (`422`).
   - Kekebalan (*immutability*) snapshot checklist inspeksi dan snapshot harga `WorkOrderItem`.
   - Penandaan otomatis `needs_verification` saat nilai odometer check-in lebih kecil dari odometer sebelumnya.
   - Penegakan `WorkOrderStateMachine` (blokir `Dikerjakan` tanpa approval estimasi, blokir `Siap Diambil` tanpa lulus QC, blokir lompatan ilegal, wajib alasan pembatalan).
4. **`Tests\Feature\Phase2A\OperationalIsolationAndWebTest` (`2 tests`)**:
   - Isolasi lintas-tenant penuh antara Tenant A dan Tenant B pada Booking, Check-in, dan Work Order.
   - Isolasi lintas-cabang staf (`Service Advisor` Cabang Jakarta ditolak mengakses/membuat transaksi Cabang Bandung).
   - Pengujian halaman Web Dashboard Operasional, Booking, Verifikasi DP, Check-in, dan Detail Work Order 12 Tab.
5. **`Tests\Feature\Audit\Phase2EndToEndAuditTest` (`1 comprehensive multi-tenant E2E test`, `56 assertions`)**:
   - Simulasi paralel lintas **2 Tenant** (`Bengkel Maju Jaya` & `Bengkel Sentosa Motor`) dan **3 Cabang** (`Cabang Jakarta Selatan`, `Cabang Bandung Utara`, `Cabang Surabaya Pusat`).
   - Uji regresi penuh untuk seluruh 6 perbaikan audit (`FAIL-01` s.d. `FAIL-06`):
     - `FAIL-01`: Refund DP pada booking `mandatory` sebelum check-in mengembalikan status `confirmed` ke `waiting_dp`.
     - `FAIL-02`: Verifikasi dana transfer terlambat pasca-pembatalan booking mencatat `overpayment_amount` tanpa merebut kembali slot yang telah dilepas.
     - `FAIL-03`: Penolakan pencampuran `customer_id` dan `vehicle_id` berbeda pemilik dalam satu tenant (`422`).
     - `FAIL-04`: Penolakan `discount_amount > qty * unit_price` (`422`) demi konsistensi persamaan akuntansi WO.
     - `FAIL-05`: Kenaikan penghitung `attempts` pada `VehicleIntegrationService::retryEvent()` hingga transisi ke `failed` saat mencapai `max_attempts`.
     - `FAIL-06`: Penolakan penggunaan ulang `Idempotency-Key` pembayaran DP lintas booking berbeda (`422`).
   - Verifikasi konsistensi akhir saldo `booking_slots.booked_count`, saldo bersih DP, relasi 1:1 WO, tanda tangan HMAC `SandboxPaymentGatewayProvider`, alur Estimasi V1/V2 & Mekanik Phase 2B, serta konfirmasi status `NOT IMPLEMENTED` untuk skema subfase 2C–2E.
6. **`Tests\Feature\Phase2B\EstimateVersioningAndOtpApprovalTest` (`2 tests`)**:
   - Penyusunan Estimasi `V1`, revisi `V2` & `V3` dengan jaminan *immutability* versi terdahulu.
   - Keamanan tautan sementara OTP (`token_hash` & `otp_hash` tidak pernah disimpan plaintext, penolakan keputusan sebelum verifikasi OTP, penguncian *brute-force* setelah 5 percobaan salah, penolakan tautan kedaluwarsa, serta pemakaian tunggal *single-use*).
   - Alur penolakan revisi `V2` yang membatalkan item tambahan baru sekaligus mengembalikan izin pengerjaan ke cakupan `V1` yang telah disetujui.
   - Penegakan aturan otorisasi kendaraan Armada: pengemudi biasa ditolak (`403`) menyetujui estimasi armada, dan PIC Fleet Manager divalidasi terhadap `approval_limit_amount`.
7. **`Tests\Feature\Phase2B\MechanicAssignmentAndWorkLogTest` (`1 test`)**:
   - Pembatasan cakupan data Mekanik: hanya dapat melihat dan mencatat log pada Work Order yang ditugaskan kepadanya (`403` pada WO lain) serta penyembunyian rincian harga estimasi bila tidak diberi permission finansial.
   - Penegakan gerbang eksekusi mekanik (dilarang `start`/`complete` sebelum estimasi disetujui dan status WO `in_progress`).
   - Pengajuan `additional_finding` beserta foto bukti teknis privat -> konversi SA menjadi Estimasi `V2` -> penguncian kembali WO hingga `V2` disetujui.
   - Idempotensi sinkronisasi *batch* draft offline (`POST /api/v1/mechanic-tasks/sync-batch` dengan `client_draft_uuid`).
8. **`Tests\Feature\Phase2C\InventoryReservationAndNegativeStockTest` (`1 test`)**:
   - Reservasi otomatis suku cadang saat estimasi disetujui (`qty_on_hand` tetap utuh, `qty_reserved` bertambah).
   - Pemotongan stok fisik (`wo_consumption`), retur ke gudang (`wo_return`), serta pelepasan otomatis seluruh reservasi aktif ketika Work Order dibatalkan (`reservation_release`).
   - Pencegahan stok tidak cukup & stok negatif (`422`), perlindungan *immutability* `StockMovement`, serta isolasi lintas-tenant suku cadang.
9. **`Tests\Feature\Phase2C\StockOpnameAndInterBranchTransferTest` (`1 test`)**:
   - Pemisahan wewenang Stock Opname: Petugas Gudang menghitung fisik (`pending_approval`) dan ditolak menyetujui sendiri (`403`), sedangkan persetujuan Manager menghasilkan mutasi `stock_adjustment`.
   - Transfer stok antar cabang 2 tahap (`in_transit` → `received`): barang dalam perjalanan tidak dapat dipakai di cabang tujuan maupun dikonfirmasi oleh staf cabang asal (`403`), dan baru menambah stok cabang tujuan setelah dikonfirmasi penerima.
10. **`Tests\Feature\Phase2D\InvoiceDpAllocationAndVoidReissueTest` (`1 test`, `42 assertions`)**:
    - Penerbitan Invoice dari item WO sah dan alokasi otomatis DP Booking (`payment_allocations`), serta penolakan refund DP dari sisi Booking selama masih terikat pada Invoice aktif (`422`).
    - Larangan penghapusan fisik Invoice (`LogicException`) dan alur *Void & Reissue* yang otomatis mengembalikan serta mengalokasikan ulang DP ke invoice pengganti.
    - Pembayaran bertahap, kelebihan bayar (`overpayment_amount`), proteksi `Idempotency-Key`, refund kelebihan bayar, persetujuan kredit tempo khusus Manager/Owner (`403` untuk Kasir), serta render halaman Cetak A4 & Struk Termal 80mm.
11. **`Tests\Feature\Phase2E\QcHandoverFleetNotificationsAndReportsTest` (`1 test`, `60+ assertions`)**:
    - Siklus *Quality Control* (`failed_rework` mengembalikan WO ke `in_progress`; `passed` mengubah ke `ready_for_pickup` dan menerbitkan notifikasi `wa.me/62...` otomatis).
    - Gate finansial Serah Terima Kendaraan (ditolak `422` sebelum Invoice lunas / kredit tempo disetujui; saat lunas berhasil memperbarui odometer kendaraan & menutup WO ke `completed`).
    - Manajemen Perusahaan Armada (`fleet_users`: akun `viewer` ditolak `403` menyetujui estimasi; akun `pic_approver` divalidasi terhadap `approval_limit` personal; akurasi rekap tagihan gabungan & sisa plafon kredit).
    - Akurasi 7 Laporan Operasional P0 (DP tanpa Invoice dicatat sebagai kewajiban titipan DP dan **tidak** dihitung sebagai penjualan; akurasi Laba Kotor Suku Cadang berbasis snapshot HPP; ekspor CSV; serta isolasi cabang & lintas-tenant).
12. **`mobile/test/widget_test.dart` (`4 Flutter automated unit & widget tests`)**:
    - Pemformatan ribuan titik Indonesia (`150.000`), petunjuk besaran (`150 rb`, `1,5 jt`), dan *input formatter* anti-salah nol.
    - Antrean draft offline mekanik (`MechanicOfflineQueue`), persistensi disk lokal, larangan mutasi stok/keuangan offline, dan sinkronisasi idempoten `client_draft_uuid`.
    - Navigasi berbasis role saat login Mekanik (`MechanicHomeScreen`) vs Portal Pelanggan / PIC Armada (`CustomerFleetHomeScreen`) beserta persetujuan estimasi dari aplikasi mobile.
13. **`Tests\Feature\Phase2GH\OutboxWebhookAndPurchasingTest` (`1 test`)**:
    - Sesi Payment Gateway Sandbox, penolakan signature HMAC palsu (`401`), konfirmasi otomatis saat signature sah, dan pengabaian webhook duplikat secara idempoten.
    - Penyelesaian Work Order tetap sukses (`completed`) saat API Aplikasi Kendaraan mengalami gangguan (`retrying` pada `integration_outboxes`) dan berhasil `synced` saat di-retry.
    - Pendaftaran pemasok, penerbitan PO, penerimaan GRN bertahap (`partially_received`) & penuh (`received`), penolakan penerimaan melebihi pesanan (`422`), serta akurasi HPP rata-rata tertimbang.
14. **`Tests\Feature\Phase3Pilot\PilotReadinessMigrationUatAndReconciliationTest` (`1 test`)**:
    - Validasi Data Cleaning & Dry-Run migrasi CSV (telepon ganda masuk *manual review*, plat tidak valid & stok negatif ditolak tanpa menulis DB), pencegahan impor ganda *checksum* SHA-256, *safe rollback*, dan pencatatan saldo stok awal khusus sebagai `opening_balance`.
    - Simulasi UAT Skenario A–E lintas 2 cabang (`JKT-SLT` & `BDG-UTR`), ketidakbentrokan nomor dokumen antar cabang, serta eksekusi gerbang `pilot:reconcile` & `pilot:readiness-audit` (`0` selisih stok & `0` selisih invoice — `READY FOR PILOT`).
