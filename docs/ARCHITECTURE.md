# Arsitektur Sistem — Bengkel Management System (BMS SaaS)

Dokumen ini mendefinisikan keputusan arsitektur perangkat lunak, strategi isolasi Multi-Tenant & Multi-Branch, desain kontrol akses berbasis peran (RBAC), mesin status operasional (State Machine), pola adapter integrasi eksternal, arsitektur aplikasi mobile Flutter, serta standar keamanan dan performa.

---

## 1. Gambaran Umum Arsitektur Tingkat Tinggi

BMS dibangun menggunakan pola **Modular Monolith Backend + REST APIFirst untuk Mobile & Integrasi Eksternal** di atas Laravel 13 dan MySQL 8.4. Pendekatan ini dipilih karena:
1. Menjamin **konsistensi transaksional ACID** penuh antara Work Order, Estimasi, Reservasi Stok, Pengeluaran Barang, Alokasi DP, dan Invoice dalam satu database transaksi.
2. Menyederhanakan deployment dan pemeliharaan tim, sembari memisahkan batas modul (`Domain Services` & `Contracts/Adapters`) secara tegas sehingga siap diekstrak bila skala meningkat.
3. Menyediakan antarmuka web responsif berkecepatan tinggi melalui **Laravel Blade + Tailwind CSS + Alpine.js**, sekaligus melayani **Aplikasi Mobile Flutter** dan **Integrasi Aplikasi Kendaraan / Payment Gateway** melalui **Laravel Sanctum REST API (`/api/v1`)**.

```mermaid
flowchart TB
    subgraph Clients["Lapisan Klien (Client Layer)"]
        WebAdmin["Web App Desktop/Tablet<br/>(Admin Bengkel, Owner, Manager, SA, Gudang, Kasir)"]
        WebPortal["Web Portal & OTP Link<br/>(Pelanggan, Fleet PIC, Platform Super Admin)"]
        FlutterApp["Aplikasi Mobile Flutter (Android & iOS)<br/>(Mekanik Offline-First, Pelanggan, Fleet)"]
    end

    subgraph Edge["Keamanan Tepi & Routing"]
        HTTPS["HTTPS / TLS + Rate Limiter + Security Headers"]
    end

    subgraph Core["Laravel 13 Modular Backend"]
        Middleware["Security & Context Middleware<br/>(Auth, IdentifyTenant, EnsureBranchAccess, SubscriptionGuard)"]
        Controllers["Thin Controllers & FormRequests<br/>(Web Controllers + REST API v1 Controllers)"]
        Policies["RBAC & Ownership Policies<br/>(9 Role + Granular Permissions)"]
        Services["Transactional Domain Services & State Machines<br/>(Booking, CheckIn, WO, Estimate, Inventory, Purchasing, Billing, Reporting)"]
        Adapters["Integration & Payment Adapters<br/>(VehiclePlatformAdapterInterface, PaymentGatewayAdapterInterface)"]
        Queue["Async Queue Workers & Scheduler<br/>(TenantAwareJob, Outbox/Inbox Webhook Processor)"]
    end

    subgraph Data["Penyimpanan & Infrastruktur"]
        MySQL[("MySQL 8.4<br/>Shared Schema + Strict tenant_id & branch_id<br/>InnoDB + Row Locking + CHECK Constraints")]
        PrivateStorage[("Private File Storage<br/>storage/app/private/tenants/{tenant_uuid}/...")]
        Redis[("Queue & Cache Store<br/>Database / Redis")]
    end

    subgraph External["Sistem Eksternal"]
        VehicleApp["Aplikasi Manajemen Kendaraan Eksisting<br/>(OAuth 2.0 / OIDC + REST API + Webhook / Mock API)"]
        PG["Payment Gateway Provider<br/>(DP Booking Direct Settlement + Webhook)"]
        WA["WhatsApp Deep Link / Future WA API"]
    end

    WebAdmin --> HTTPS
    WebPortal --> HTTPS
    FlutterApp --> HTTPS
    HTTPS --> Middleware
    Middleware --> Controllers
    Controllers --> Policies
    Policies --> Services
    Services --> MySQL
    Services --> PrivateStorage
    Services --> Queue
    Queue --> Redis
    Services --> Adapters
    Queue --> Adapters
    Adapters <--> VehicleApp
    Adapters <--> PG
    Services --> WA
```

---

## 2. Arsitektur Multi-Tenant & Multi-Branch (Defense-in-Depth)

### 2.1 Hierarki Isolasi Data

```mermaid
flowchart TD
    Platform["Platform SaaS (Global Context)<br/>Super Admin, Subscription Plans"] --> Tenant["Tenant / Bengkel (tenant_id)<br/>Profil Bengkel, Langganan, Katalog Suku Cadang, Pelanggan, Armada, Kendaraan"]
    Tenant --> Branch["Cabang Bengkel (branch_id)<br/>Booking, Work Order, Stok per Cabang, PO, Invoice, Kas/Pembayaran"]
    Branch --> UserScope["Penugasan Pengguna & Kepemilikan<br/>Mekanik -> WO Ditugaskan | Pelanggan -> Kendaraan Sendiri | Fleet PIC -> Armada Perusahaan"]
```

### 2.2 Pilihan Strategi: Shared Database, Shared Schema dengan Isolasi Berlapis
Sesuai spesifikasi database terpusat ber-relasi (`tenant_id` wajib di seluruh tabel bisnis, `branch_id` wajib di seluruh tabel operasional), sistem menerapkan **6 Lapisan Pertahanan Isolasi Tenant (Zero Frontend Trust)**:

1. **Lapisan Model & Eloquent Global Scope (`BelongsToTenant` & `BelongsToBranch`)**:
   - Setiap model bisnis menggunakan trait `BelongsToTenant` yang mendaftarkan `TenantScope` (`WHERE <table>.tenant_id = :current_tenant_id`).
   - Hook `creating` pada trait otomatis mengisi `tenant_id` dari konteks `TenantContext` aktif dan menolak manipulasi `tenant_id` dari request payload.
   - Setiap model operasional cabang menggunakan trait `BelongsToBranch`. Untuk pengguna non-Owner, query otomatis dibatasi pada daftar `branch_id` yang ditugaskan di tabel `branch_user` (atau cabang aktif di sesi/header `X-Branch-ID` yang telah diverifikasi).
2. **Lapisan Middleware Konteks (`ResolveTenantContext`, `EnsurePlatformAdmin`, `EnsureTenantUser`, `EnsureSubscriptionWritable`, `CheckPermission`)**:
   - `ResolveTenantContext` ditempatkan secara eksplisit **sebelum `SubstituteBindings`** pada daftar prioritas middleware Laravel (`bootstrap/app.php`) agar *Route Model Binding* (`{branch}`, `{customer}`, `{vehicle}`) selalu tunduk pada `TenantScope` yang bersifat *fail-closed* (`WHERE 1 = 0` jika tanpa konteks tenant).
   - Memastikan pengguna terautentikasi terikat ke `tenant_id` yang valid (kecuali `super_admin` di rute `/platform/*`).
   - Memvalidasi bahwa `active_branch_id` (sesi web atau header `X-Branch-ID`) benar-benar milik `tenant_id` tersebut dan penggunanya terdaftar pada cabang tersebut.
   - Memeriksa status langganan tenant (`EnsureSubscriptionWritable`). Jika masa aktif atau trial berakhir (`expired`/`cancelled`), mutasi data baru (`POST`/`PUT`/`PATCH`/`DELETE`) diblokir dengan kode `SUBSCRIPTION_INACTIVE`, sedangkan pembacaan dan ekspor data historis tetap diizinkan.
3. **Lapisan Validasi Request (`TenantScopedRules`)**:
   - Seluruh `FormRequest` dilarang menggunakan `exists:vehicles,id` atau `unique:spareparts,sku` mentah tanpa filter tenant.
   - Disediakan helper `TenantRule::exists($table, $column)` dan `TenantRule::unique($table, $column)` yang selalu mengunci `WHERE tenant_id = currentTenantId()`, mencegah serangan *Cross-Tenant ID Enumeration*.
4. **Lapisan Integritas Relasi Silang (`CrossTenantGuardObserver`)**:
   - Sebelum menyimpan transaksi (misal `WorkOrder`), service dan observer memverifikasi `customer.tenant_id === vehicle.tenant_id === branch.tenant_id === work_order.tenant_id`.
5. **Lapisan Penyimpanan Berkas Privat & Ekspor (`TenantStorageService`)**:
   - Foto kendaraan, foto pekerjaan mekanik, bukti transfer, dan hasil ekspor disimpan di disk privat `storage/app/private/tenants/{tenant_uuid}/branches/{branch_uuid}/{module}/...` (tidak pernah di folder publik `public/storage`).
   - Pengambilan file wajib melewati endpoint terautentikasi (`/files/{uuid}`) yang memeriksa `tenant_id` dan `Policy` sebelum mengalirkan respons stream.
6. **Lapisan Antrean Asinkron (`TenantAwareJob`)**:
   - Semua Job queue dan event listener menyimpan `tenant_id` serta `branch_id` pada payload dan memulihkan `TenantContext` sebelum `handle()` dieksekusi, lalu membersihkannya pada blok `finally` agar tidak bocor antar job pada worker daemon.

---

## 3. Matriks Role, Cakupan Data, dan Hak Akses (RBAC)

Sistem menyediakan **9 Role Utama** dengan permission granular yang dapat dikonfigurasi per bengkel (menggunakan `spatie/laravel-permission` mode `teams` berbasis `tenant_id` + Laravel Policies):

| No | Kode Role | Nama Role | Cakupan Data (Data Scope) | Hak Akses Utama & Pembatasan Ketat |
| :-: | :--- | :--- | :--- | :--- |
| 1 | `super_admin` | Super Admin / Platform Admin | Platform Global | Mengelola tenant, paket langganan, aktivasi manual langganan, status langganan per cabang, monitoring sistem & audit platform. Tidak mencampuri transaksi harian tanpa jejak audit eksplisit. |
| 2 | `owner` | Owner Bengkel | Seluruh Cabang dalam 1 Tenant | Profil bengkel, tambah/kelola cabang, manajemen seluruh user & konfigurasi permission, lihat seluruh laporan per cabang maupun gabungan, persetujuan tingkat tinggi. |
| 3 | `manager` | Manager Bengkel | Cabang yang Ditugaskan (1..N) | Supervisi operasional cabang, **persetujuan pembayaran tempo (`credit_tempo`)**, persetujuan pembatalan invoice/refund, persetujuan stock opname, laporan cabang. |
| 4 | `service_advisor` | Service Advisor (SA) | Cabang Aktif | Kelola pelanggan & kendaraan, booking & walk-in, check-in kendaraan, inspeksi awal & foto, pembuatan WO, penyusunan & revisi estimasi, kirim link persetujuan/WA, penugasan mekanik, QC & serah terima kendaraan. |
| 5 | `mechanic` | Mekanik | **Hanya WO yang Ditugaskan Padanya** | Melihat daftar tugas miliknya saja, catat waktu mulai/jeda/selesai, isi checklist teknis, unggah foto & catatan pekerjaan, ajukan permintaan suku cadang / temuan tambahan ke SA. Tidak dapat melihat harga/keuangan sensitif bila dibatasi permission. |
| 6 | `warehouse` | Petugas Gudang | Cabang Aktif | Master suku cadang & kategori, reservasi & pengeluaran barang untuk WO, penerimaan barang PO, pembuatan & konfirmasi transfer stok antar cabang, stock opname, pantau stok minimum. |
| 7 | `cashier` | Kasir | Cabang Aktif | Verifikasi/pencatatan DP booking, terbitkan invoice dari WO, alokasi DP ke invoice, terima pembayaran (tunai/transfer/sebagian), ajukan tempo ke Manager, batalkan & terbitkan ulang invoice dengan alasan, cetak invoice & struk. |
| 8 | `customer` | Pelanggan | **Hanya Kendaraan & Transaksi Miliknya** | Booking online, pantau status WO real-time, lihat hasil inspeksi & foto, setujui/tolak estimasi, lihat riwayat servis & unduh invoice miliknya. |
| 9 | `fleet_manager` | Fleet Manager (PIC Armada) | **Kendaraan & Transaksi Perusahaan Armadanya** | Kelola daftar kendaraan & pengemudi armada perusahaan, **wewenang tunggal menyetujui/menolak estimasi kendaraan armada** (pengemudi biasa dilarang menyetujui estimasi), pantau tagihan per WO & riwayat servis armada. |

---

## 4. Desain Alur Bisnis & State Machine Inti

### 4.1 State Machine Work Order (WO) & Aturan Penguncian
Work Order memiliki **9 status resmi**. Transisi status dikendalikan secara ketat oleh `WorkOrderStateMachine` di dalam transaksi database:

```mermaid
stateDiagram-v2
    [*] --> booking: Dari Booking Terjadwal
    [*] --> checked_in: Walk-in Check-in Langsung
    booking --> checked_in: Kendaraan Tiba & Check-in + Inspeksi Awal
    booking --> cancelled: Pembatalan Booking

    checked_in --> waiting_approval: SA Menyusun & Mengirim Estimasi (v1)
    checked_in --> cancelled: Dibatalkan Sebelum Estimasi

    waiting_approval --> in_progress: Estimasi Disetujui + Stok Tersedia (Reservasi Otomatis)
    waiting_approval --> waiting_parts: Estimasi Disetujui + Stok Kurang (Reservasi Parsial)
    waiting_approval --> cancelled: Estimasi Ditolak Final & WO Dibatalkan

    in_progress --> waiting_approval: Pekerjaan/Biaya Tambahan Menaikkan Total (Estimasi v2+)
    in_progress --> waiting_parts: Menunggu Pengadaan Suku Cadang
    in_progress --> quality_control: Seluruh Pekerjaan Mekanik Selesai & Barang Digunakan
    in_progress --> cancelled: Dibatalkan (Lepas Reservasi / Retur Barang)

    waiting_parts --> in_progress: Suku Cadang Tersedia & Direservasi
    waiting_parts --> waiting_approval: Perubahan Part Menaikkan Harga (Estimasi Baru)
    waiting_parts --> cancelled: Dibatalkan (Lepas Reservasi)

    quality_control --> in_progress: Rework (Gagal QC)
    quality_control --> ready_for_pickup: Lulus QC + Invoice Diterbitkan

    ready_for_pickup --> completed: Serah Terima Kendaraan + (Invoice Lunas ATAU Tempo Disetujui Manager)
    completed --> [*]
    cancelled --> [*]
```

### 4.2 Alur Versi Estimasi & Persetujuan Pelanggan / Armada
1. Estimasi awal membuat `EstimateVersion` (`version_number = 1`) dengan snapshot item & harga utuh.
2. Pelanggan atau PIC Armada menyetujui melalui:
   - Portal Pelanggan / Portal Fleet (terautentikasi), atau
   - **Temporary Approval Link Berpengaman OTP**: URL unik bertanda tangan (`signed URL` + hash token di DB) yang memerlukan verifikasi kode OTP 6 digit sebelum tombol Setuju/Tolak dapat dieksekusi, lengkap dengan pembatasan percobaan (*rate limit*).
3. Begitu disetujui:
   - Rekaman `EstimateApproval` disimpan permanen (penyetuju, role/PIC, waktu, versi estimasi, kanal, IP, User-Agent).
   - `InventoryService::reserveForWorkOrder()` mereservasi suku cadang pada cabang terkait.
   - Barulah WO diizinkan masuk ke `Dikerjakan` (`in_progress`) atau `Menunggu Suku Cadang` (`waiting_parts`).
4. Apabila di tengah pengerjaan mekanik menemukan kerusakan tambahan atau terdapat kenaikan harga:
   - SA membuat `EstimateVersion` baru (`version_number = n + 1`, mengacu ke `previous_version_id`).
   - Jika `grand_total` naik atau ada item berbayar baru, status WO dikembalikan ke `Menunggu Persetujuan` (item tambahan dikunci hingga versi baru disetujui).

### 4.3 Alur Akuntansi Stok (Reservasi vs Konsumsi Aktual vs Transfer Cabang)
Setiap suku cadang di tiap cabang pada tabel `branch_stocks` memelihara dua angka kunci dengan konstrain database ketat:
- `qty_on_hand`: Fisik barang yang ada di gudang cabang (`>= 0`).
- `qty_reserved`: Barang yang sedang dikunci untuk WO yang estimasinya sudah disetujui namun belum dikeluarkan fisik (`>= 0` dan `<= qty_on_hand`).
- `qty_available = qty_on_hand - qty_reserved` (`>= 0`).

| Kejadian Bisnis | Perubahan `qty_on_hand` | Perubahan `qty_reserved` | Catatan `stock_movements` |
| :--- | :---: | :---: | :--- |
| Penerimaan Barang PO (GRN) | `+N` | `0` | `purchase_receive` (`+N`) |
| Estimasi WO Disetujui | `0` | `+N` | Belum mengurangi fisik (catat di `stock_reservations`) |
| Pengeluaran Barang ke WO (Digunakan) | `-N` | `-N` | `wo_issue` (`-N`, referensi `work_order_id`) |
| WO Dibatalkan (Sebelum Digunakan) | `0` | `-N` | Reservasi dilepas (`released`), fisik tetap utuh |
| Transfer Cabang: Dikirim Cabang Asal | `-N` (Asal) | `0` | `transfer_out` (`-N` di cabang asal; status `in_transit`) |
| Transfer Cabang: Dikonfirmasi Cabang Tujuan | `+N` (Tujuan) | `0` | `transfer_in` (`+N` di cabang tujuan setelah konfirmasi penerima) |

### 4.4 Alur Keuangan: Uang Muka (DP), Invoice Immutable, & Pembayaran Tempo
1. **DP Booking Bukan Penjualan**:
   - Saat pelanggan membayar DP Booking (tunai/transfer/payment gateway), dana dicatat di `booking_payments` sebagai **Titipan Uang Muka Pelanggan**, **bukan** pendapatan penjualan.
   - Ketika Invoice diterbitkan dari WO, kasir/sistem mengalokasikan DP tersebut (`dp_applied_amount`) untuk memotong `balance_due = grand_total - dp_applied_amount - paid_amount`.
   - Laporan Penjualan menghitung nilai dari Invoice sah yang diterbitkan (`issued`/`paid`/`credit_approved`), sedangkan Laporan Pembayaran merinci arus kas masuk beserta alokasi DP tanpa perhitungan ganda (*double counting*).
2. **Larangan Hapus Invoice (`Void & Reissue`)**:
   - Invoice dengan status selain `draft` dilindungi oleh Policy dan Model Guard dari `DELETE` maupun `forceDelete`.
   - Jika terjadi kesalahan penagihan setelah terbit, kasir/manager menjalankan aksi **Pembatalan & Penerbitan Ulang (`Void & Reissue`)** dengan alasan wajib (`void_reason`), menandai invoice lama `voided`, dan menerbitkan nomor invoice baru yang tertaut melalui `replaces_invoice_id`.

---

## 5. Arsitektur Integrasi Aplikasi Kendaraan & Payment Gateway

### 5.1 Integrasi Aplikasi Kendaraan (`VehiclePlatformAdapterInterface`)
- **Prinsip Sumber Kebenaran**: Aplikasi Kendaraan eksternal adalah sumber utama identitas master kendaraan (`external_vehicle_id`), sedangkan BMS adalah sumber utama riwayat & status servis. Plat nomor disimpan sebagai atribut pencarian yang dapat berubah dan **bukan** primary identifier.
- **Pola Adapter & Degradasi Anggun (*Graceful Fallback*)**:
  - `VehiclePlatformAdapterInterface` mendefinisikan metode standar: `searchVehicles()`, `getVehicleOwner()`, `registerVehicle()`, `syncOdometer()`, `pushServiceStatus()`, dan `pushServiceHistory()`.
  - Implementasi fase awal menyediakan `MockVehiclePlatformAdapter` (beserta endpoint simulasi terisolasi) dan `HttpVehiclePlatformAdapter` berbasis OAuth 2.0 Client Credentials / OIDC tanpa mengasumsikan skema proprietary eksternal di luar layer mapper.
  - Data kendaraan terakhir disalin ke tabel lokal `vehicles` (`last_synced_at`). Jika integrasi dimatikan per tenant atau API eksternal sedang gangguan, operasional bengkel tetap berjalan 100% menggunakan cache lokal dan menumpuk event sinkronisasi di `integration_events`.
- **Idempotency & Retry**:
  - Setiap event masuk/keluar memiliki `event_uuid` unik (`UNIQUE` constraint pada `integration_events.event_uuid`) untuk menolak pemrosesan ganda.
  - Pengiriman gagal dijadwalkan ulang secara otomatis dengan *exponential backoff* (misal 1m, 5m, 15m, 1h, 6h) hingga batas percobaan maksimum sebelum masuk antrean `dead_letter` di dashboard monitoring integrasi.

### 5.2 Adapter Payment Gateway (`PaymentGatewayAdapterInterface`)
- Aktif pada fase pertama khusus untuk **Pembayaran DP Booking**, namun menggunakan kontrak polimorfik (`PayableTransaction`) sehingga siap diaktifkan untuk pembayaran Invoice online pada iterasi berikutnya tanpa merombak arsitektur.
- Mendukung status: `pending`, `success`, `failed`, `expired`, serta proses `refund`.
- Kredensial merchant tiap bengkel disimpan terenkripsi (`encrypted:array`) di backend database (`tenant_payment_gateways`) agar penyelesaian dana (*settlement*) langsung menuju rekening bengkel masing-masing sesuai kapabilitas provider, dan **tidak pernah** dikirim ke frontend maupun aplikasi Flutter.
- Endpoint webhook memverifikasi tanda tangan kriptografis (HMAC/Signature Header) dan memeriksa `idempotency_key` + `provider_transaction_id` di dalam transaksi database terkunci.

---

## 6. Arsitektur Aplikasi Mobile Flutter (`mobile/`)

Aplikasi Flutter dirancang dengan pendekatan **Clean Architecture + Feature-First** untuk Android dan iOS:
- **State Management**: `flutter_riverpod` untuk reaktivitas state yang teruji dan mudah di-unit-test.
- **Networking**: `dio` dengan interceptor otomatis untuk injeksi Bearer Token Sanctum, header `X-Branch-ID`, penanganan error terstandar Bahasa Indonesia, dan pendeteksi status jaringan.
- **Offline Draft & Sync Engine (Khusus Produktivitas Mekanik)**:
  - Menggunakan database lokal **Drift (SQLite)** di perangkat untuk menyimpan *draft* checklist inspeksi, catatan pekerjaan, waktu mulai/selesai, dan antrean foto terkompresi ketika sinyal di area kolong mobil/gudang bengkel lemah.
  - Setiap draft diberi `client_draft_uuid` (UUID v4) di sisi perangkat. Saat koneksi pulih, `SyncWorker` mengirim antrean ke backend; backend menjamin idempotensi melalui indeks unik `(tenant_id, client_draft_uuid)` sehingga tidak pernah terjadi duplikasi log meskipun request terkirim ulang.
- **Tiga Pengalaman Pengguna Sesuai Role**:
  1. **Mode Mekanik**: Antarmuka tombol besar, kontras jelas, fokus pada Daftar Tugas Hari Ini, Detail WO, Timer Mulai/Selesai, Checklist Inspeksi, Kamera Foto Pekerjaan, dan Permintaan Suku Cadang.
  2. **Mode Pelanggan**: Booking servis, pelacakan progres WO secara visual, persetujuan estimasi, dan riwayat servis kendaraan.
  3. **Mode Fleet Manager**: Pantauan status kendaraan perusahaan di bengkel, persetujuan estimasi armada, dan ringkasan tagihan per WO.

---

## 7. Desain UI/UX, Keamanan, Performa, & Kepatuhan UU PDP

### 7.1 Standar Desain UI/UX
- **Bahasa & Format**: 100% Bahasa Indonesia baku operasional bengkel; seluruh nominal uang diformat dalam Rupiah (`Rp 1.250.000`).
- **Palet & Tipografi Profesional**: Warna netral bersih (`Slate` untuk struktur navigasi & teks) dipadukan aksen utama biru industri (`Blue-600`/`Indigo-600`) dan badge semantik yang konsisten untuk 9 status WO (Abu-abu, Biru Muda, Kuning Amber, Biru Aktif, Oranye, Ungu, Hijau Zamrud, Hijau Tua, Merah).
- **Komponen Blade Reusable**: Sidebar kolapsibel sesuai hak akses role, pemilih cabang aktif di Topbar (khusus Owner/multi-branch user), kartu KPI, tabel data dengan pencarian cepat (Plat Nomor, VIN, Telepon, No. WO) + filter + pagination, modal konfirmasi untuk seluruh aksi destruktif/finansial, *empty states*, *skeleton/loading states*, dan tampilan cetak termal/A4.

### 7.2 Keamanan, Target Performa, & Kepatuhan UU No. 27 Tahun 2022 (UU PDP)
- **Keamanan**: Wajib HTTPS di produksi, CSRF protection di seluruh form web, validasi ketat server-side, *rate limiting* khusus pada login, pencarian publik, webhook, dan verifikasi OTP, validasi MIME + ukuran file unggahan gambar, serta penyimpanan file privat.
- **Kepatuhan UU PDP**:
  - Pencatatan persetujuan pemrosesan data pribadi (`pdp_consent_at`) saat registrasi tenant/pelanggan.
  - Pembatasan akses data pribadi berdasarkan prinsip *least privilege* (misal mekanik tidak perlu melihat alamat rumah atau detail finansial pelanggan bila tidak relevan).
  - Masking atribut sensitif di log aplikasi, enkripsi kredensial pada database, hak koreksi data profil pelanggan, serta retensi dokumen keuangan sesuai ketentuan perpajakan Indonesia.
- **Performa (< 2 Detik P95) & Ketersediaan (99,5%+)**:
  - Indeks komposit terarah dimulai dengan `tenant_id` dan `branch_id` pada seluruh kolom pencarian utama (`license_plate`, `vin`, `phone`, `wo_number`, `status`, `created_at`).
  - Pencegahan masalah query *N+1* (`Model::preventLazyLoading(!app()->isProduction())` selama pengembangan).
  - Agregasi dashboard menggunakan query terindeks teroptimasi dan cache singkat bertanda tenant (`Cache::tags(["tenant:{$id}"])`).
  - Jadwal backup database & storage otomatis harian (`spatie/laravel-backup` / cron terenkripsi) dengan prosedur uji pemulihan (*restore verification*).
