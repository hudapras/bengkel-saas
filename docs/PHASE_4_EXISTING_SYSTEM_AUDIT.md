# PHASE 4 — Audit Sistem Eksisting & Analisis Kesenjangan (`PHASE_4_EXISTING_SYSTEM_AUDIT.md`)

**Tanggal Audit**: 2026-11-29  
**Cakupan**: Evaluasi menyeluruh hasil Phase 1, Phase 2A–2H, dan Phase 3 (termasuk Audit Independen Phase 3) sebelum pengembangan fitur lanjutan P1 & P2 pada Phase 4.  
**Status Lingkungan Saat Ini**: **`READY FOR PILOT` (Development / Staging)** — *Pilot operasional lapangan nyata belum ditandatangani pemilik bengkel (`docs/PHASE_3_PILOT_SIGNOFF.md`), sehingga sistem TIDAK diklaim siap produksi penuh (`READY FOR PRODUCTION`). Pengembangan Phase 4 dilaksanakan di atas fondasi yang telah lulus 42/42 pengujian otomatis (`818 assertions`) tanpa merusak kompatibilitas skema maupun transaksi P0.*

---

## 1. Kondisi Repository, Arsitektur & Fondasi P0

- **Git & Struktur Kode**: Cabang aktif `master` (`Laravel 13.44.1`, `PHP 8.5.11`, `MySQL 8.0`, `Tailwind CSS v4` bertema *iOS Liquid Glass*, `<x-ui.number-input>` format ribuan Indonesia, dan `Flutter 3.29.3` pada `mobile/`).
- **Keamanan Multi-Tenant & Multi-Cabang**: `BelongsToTenant` (`TenantScope`), `BelongsToBranch` (`BranchScope`), `ResolveTenantContext`, `RbacCatalog` (9 peran), `TenantStorageService` (ACL berkas lintas-tenant & intra-tenant), serta `AuditLog` & `StockMovement` yang bersifat *immutable*.
- **Status Bug Pra-Phase 4**: Seluruh 7 temuan teknis pada Audit Independen Phase 3 (`AUD-P3-001` s.d. `AUD-P3-007`, mencakup *backup/restore* data+berkas, isolasi log webhook, deteksi duplikat migrasi, rekonsiliasi multi-bayar, ACL berkas intra-tenant, dan isolasi `/search`) telah berstatus **`FIXED & VERIFIED`** (`0` bug kritis terbuka).
- **Queue & Scheduler**: Antrean database aktif (`RetryVehicleIntegrationEventJob`, `DispatchServiceHistoryOutboxJob`); penjadwalan `bookings:expire-overdue-dp`, `integrations:process-outbox`, dan `pilot:backup` terdaftar di `routes/console.php`.

---

## 2. Matriks Ketersediaan Fitur P1 & P2 Menuju Phase 4

| Kode PRD | Subphase & Modul | Kondisi Sebelum Phase 4 | Kesenjangan yang Dibangun pada Phase 4 |
|---|---|---|---|
| **F-08** | **4A — Quality Control** | **Parsial (Dasar P0 tersedia)**: Tabel `quality_controls` & `quality_control_items`, lulus/rework, dan gerbang sebelum `ready_for_pickup` sudah ada. | Template checklist QC terkonfigurasi per `TenantVehicleType` (+ opsi `qc_required`), snapshot template historis *immutable*, unggah foto pemeriksaan QC (header & item), penomoran siklus percobaan (`attempt_number`), penugasan ulang otomatis + notifikasi tugas rework ke Mekanik (Web & Flutter). |
| **F-10** | **4A — Purchasing & Min-Stock Alert** | **Parsial (Dasar P0 tersedia)**: Master pemasok, PO dasar (`ordered`/`partially_received`/`received`), dan GRN penambah stok sudah ada. | Pembaruan/nonaktif pemasok & riwayat pembelian pemasok; siklus PO lengkap (`draft`, `submitted`, `approved`, `ordered`, `partially_received`, `received`, `cancelled`); GRN anti-duplikat (`idempotency_key`), pencatatan barang rusak/kurang (`qty_damaged`, `qty_short` — stok hanya bertambah sebesar barang baik), lampiran dokumen GRN, koreksi retur pemasok tercatat (`purchase_return`); pengaturan stok minimum per item-cabang, dasbor & notifikasi **Minimum Stock Alert** berfilter cabang + tautan praisi pembuatan Draft PO (tanpa auto-PO). |
| **F-13** | **4B — Service Reminder** | **Belum Tersedia** (Baru ada kolom interval di `tenant_vehicle_types` & rekomendasi teks pada payload outbox). | Tabel `service_reminders` berstatus resmi (`scheduled`, `due`, `sent`, `completed`, `cancelled`, `failed`), pembuatan otomatis dari riwayat WO selesai (tanpa mengarang perkiraan odometer jika odometer aktual kosong), command terjadwal `reminders:process-due` anti-duplikat yang mematuhi persetujuan komunikasi pelanggan, serta tampilan riwayat pengingat pada detail kendaraan. |
| **F-20** | **4B — Advanced Reporting & Export** | **Parsial (7 ringkasan dasar + CSV tersedia)**. | Laporan Laba Kotor Suku Cadang akurat (memperhitungkan retur WO & koreksi tanpa memakai harga beli terbaru untuk mengganti HPP historis; berlabel tegas **bukan laba bersih**), Laporan Nilai Stok lengkap (termasuk item bersaldo nol & status stok minimum + waktu pembaruan), Laporan Produktivitas Mekanik (waktu mulai/selesai, durasi kerja tercatat vs jumlah pengembalian dari QC tanpa ranking menyesatkan), serta ekspor **Excel (`.xlsx`)** dan **PDF (`.pdf`)** terisolasi per tenant & cabang. |
| **F-25** | **4C — Advanced Fleet Management** | **Parsial**: Master `fleet_companies`, `fleet_users` satu level limit, penautan kendaraan, dan ringkasan piutang dasar sudah ada. | Master **Divisi Armada** (`fleet_divisions`), penempatan pengguna & kendaraan per divisi beserta **riwayat perpindahan divisi kendaraan** (`fleet_vehicle_placement_histories`), **Persetujuan Bertingkat** terkonfigurasi (`fleet_approval_tiers` & `estimate_tier_approvals` *append-only* yang wajib diulang bila estimasi direvisi), **Rekap Tagihan Bulanan** tanpa membuat invoice ganda, serta **Laporan Biaya per Kendaraan** berfilter divisi & periode. |
| **F-15** | **4D — Service Warranty** | **Belum Tersedia**. | Kebijakan garansi bengkel yang dapat dikonfigurasi, registrasi `service_warranties` per WO/item, alur `warranty_claims` (`submitted` → `under_inspection` → `approved`/`rejected` dengan alasan wajib → `rework_work_order_id`), serta pencatatan biaya pengerjaan ulang terpisah (`internal_rework_cost`) tanpa menagih pelanggan secara sepihak atau menghitung pendapatan ganda. |
| **F-21** | **4E — Automatic WhatsApp** | **Hanya Manual (`wa.me` link)** di `NotificationService`. | Arsitektur adapter `WhatsAppProviderInterface` (`SandboxWhatsAppProvider` & `HttpWhatsAppCloudProvider`), kredensial khusus server terenkripsi/tersembunyi, pengiriman via Queue ber-`idempotency_key` & *retry* terbatas, pelacakan status (`queued`, `sent`, `delivered`, `read`, `failed`), verifikasi HMAC webhook tanpa bocor secret, penanganan template ditolak/tidak tersedia, serta pencatatan *consent* & mekanisme berhenti berlangganan (*opt-out*). |
| **F-22** | **4F — Online Invoice Payment** | **Hanya untuk DP Booking** (`SandboxPaymentGatewayProvider` khusus `BookingPayment`). | Perluasan konektor `PaymentGatewayInterface` yang **sama** (tanpa duplikasi gateway) untuk mendukung pembayaran Invoice online penuh maupun sebagian, penyimpanan `provider_transaction_id`, verifikasi webhook idempoten, penanganan sukses/gagal/kedaluwarsa/bayar terlambat (*overpayment*)/refund/gangguan jaringan di Web & Flutter. |

---

## 3. Rencana Eksekusi Berurutan & Strategi Keamanan Migrasi

1. **Urutan Implementasi Ketat**: `4A` → `4B` → `4C` → `4D` → `4E` → `4F` → `4G`.
2. **Keamanan Skema Database**: Seluruh migrasi Phase 4 menggunakan penambahan tabel baru dan penambahan kolom `nullable` / bernilai `default` aman pada tabel eksisting disertai metode `down()` yang teruji, sehingga **100% kompatibel mundur** dengan data Phase 1–3.
3. **Kejujuran Status Integrasi**: Pengujian WhatsApp Business API (4E) dan Online Invoice Payment (4F) diverifikasi secara menyeluruh pada mode **Sandbox/Mock**; aktivasi produksi tetap membutuhkan kredensial resmi pemilik bengkel dan tidak akan diklaim sebagai live production.
