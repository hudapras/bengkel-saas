# Desain Database & ERD Tambahan — PHASE 2A

Dokumen ini memuat ERD dan kamus skema untuk entitas operasional **PHASE 2A** (Booking, Pengaturan & Pembayaran DP, Check-in & Inspeksi, serta Work Order Core).

---

## 1. ERD Tambahan PHASE 2A

```mermaid
erDiagram
    tenants ||--o| tenant_dp_settings : "mengatur kebijakan DP"
    branches ||--o{ booking_slots : "mengunci kapasitas jam"
    booking_slots ||--o{ bookings : "menampung kuota"
    customers ||--o{ bookings : "memesan"
    vehicles ||--o{ bookings : "dijadwalkan"
    bookings ||--o{ booking_services : "memilih layanan snapshot"
    bookings ||--o{ booking_status_histories : "mencatat histori status"
    bookings ||--o{ booking_payments : "mencatat pembayaran DP"
    booking_payments ||--o{ booking_payment_refunds : "mencatat pengembalian DP"
    bookings ||--o| vehicle_checkins : "dikonversi 1:1 saat tiba"
    vehicle_checkins ||--|| checkin_inspections : "memiliki snapshot inspeksi"
    checkin_inspections ||--o{ checkin_inspection_items : "menyimpan hasil per item"
    vehicle_checkins ||--o{ checkin_photos : "menyimpan foto 7 sudut"
    vehicles ||--o{ odometer_readings : "mencatat riwayat odometer"
    bookings ||--o| work_orders : "dikonversi maksimal 1 WO"
    vehicle_checkins ||--o| work_orders : "menjadi dasar WO"
    work_orders ||--o{ work_order_items : "memuat snapshot jasa/part"
    work_orders ||--o{ work_order_status_histories : "mencatat histori transisi"
    work_orders ||--o{ work_order_attachments : "menyimpan lampiran WO"

    booking_slots {
        bigint id PK
        bigint tenant_id FK
        bigint branch_id FK
        date slot_date
        time slot_time
        smallint capacity
        smallint booked_count
    }

    bookings {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar booking_number
        boolean is_walk_in
        bigint customer_id FK
        bigint vehicle_id FK
        bigint booking_slot_id FK
        date booking_date
        time booking_time
        varchar status
        varchar dp_mode_snapshot
        decimal dp_required_amount
        decimal dp_paid_amount
        varchar dp_status
        timestamp dp_hold_expires_at
    }

    booking_payments {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint booking_id FK
        varchar payment_number
        varchar payment_method
        varchar idempotency_key UK
        decimal amount
        decimal allocated_amount
        varchar status
        bigint proof_tenant_file_id FK
        bigint verified_by FK
    }

    vehicle_checkins {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar checkin_number
        bigint booking_id UK
        bigint customer_id FK
        bigint vehicle_id FK
        bigint odometer_value
        varchar fuel_level
        text customer_complaint
    }

    work_orders {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar wo_number
        bigint booking_id UK
        bigint vehicle_checkin_id UK
        bigint customer_id FK
        bigint vehicle_id FK
        varchar status
        boolean has_approved_estimate
        boolean qc_passed
        timestamp entered_at
        timestamp target_completion_at
        timestamp completed_at
    }
```

---

## 2. Daftar Tabel Baru pada PHASE 2A (16 Tabel)

1. `document_sequences` — Penghitung nomor dokumen berurutan atomik terkunci per tenant, cabang, jenis dokumen, dan periode.
2. `tenant_dp_settings` — Pengaturan mode DP (`none`, `optional`, `mandatory`), tipe nominal/persentase, batas waktu bayar, rekening bank tujuan, dan daftar sudut foto check-in.
3. `booking_slots` — Kuota slot per cabang, tanggal, dan jam (`UNIQUE(branch_id, slot_date, slot_time)`).
4. `bookings` — Data utama booking terjadwal maupun walk-in (`(tenant_id, booking_number)` unik).
5. `booking_services` — Snapshot layanan yang dipilih pada saat booking beserta estimasi durasi & harga.
6. `booking_status_histories` — Rekam jejak perubahan status booking.
7. `booking_payments` — Pencatatan uang muka (DP) tunai, transfer manual dengan bukti privat, dan kesiapan payment gateway (`idempotency_key` unik).
8. `booking_payment_refunds` — Pencatatan pengembalian dana DP.
9. `vehicle_checkins` — Dokumen penerimaan fisik kendaraan (`booking_id` unik opsional).
10. `checkin_inspections` — Header pemeriksaan kondisi awal kendaraan beserta snapshot konfigurasi jenis kendaraan.
11. `checkin_inspection_items` — Snapshot hasil pemeriksaan per komponen (`good`, `attention`, `damaged`, `not_applicable`) beserta catatan & foto item.
12. `checkin_photos` — Dokumentasi foto kendaraan multi-sudut yang terhubung ke `tenant_files` privat.
13. `odometer_readings` — Buku catatan historis pembacaan odometer lengkap dengan sumber, pencatat, status verifikasi, dan status sinkronisasi eksternal.
14. `work_orders` — Pusat transaksi operasional (`booking_id` unik untuk mencegah konversi ganda!).
15. `work_order_items` — Daftar item jasa & suku cadang pada WO dengan snapshot harga, diskon, pajak, dan status pengerjaan.
16. `work_order_status_histories` & `work_order_attachments` *(17 jika dihitung terpisah)* — Jejak audit transisi status WO beserta lampiran berkas WO.

---

## 3. Daftar Tabel Baru pada PHASE 2B (7 Tabel + Kolom Otorisasi Armada)

1. `estimates` — Dokumen induk estimasi biaya 1:1 per Work Order (`estimate_number`, `current_version_number`, `current_version_id`, `approved_version_id`, `status`).
2. `estimate_versions` — Snapshot versi estimasi *append-only* (`V1`, `V2`, `V3`, dst.) yang tidak pernah ditimpa/dihapus, menyimpan total jasa, suku cadang, biaya tambahan, diskon, PPN, `grand_total`, dan flag `requires_new_approval`.
3. `estimate_items` — Rincian baris item snapshot per versi estimasi beserta penanda `is_additional` dan `approval_status`.
4. `estimate_approval_tokens` — Tautan persetujuan publik sementara berpengaman ganda: `token_hash` (SHA-256) + `otp_hash` (6 digit ter-hash), `attempt_count` / `max_attempts` (anti-*brute force*), `expires_at`, `used_at` (*single-use*), dan `revoked_at`.
5. `estimate_approvals` — Rekam jejak keputusan persetujuan/penolakan multi-kanal (`customer_portal`, `fleet_portal`, `otp_link`, `sa_manual`) lengkap dengan identitas penyetuju, snapshot total nilai, alamat IP, dan User-Agent.
6. `mechanic_assignments` — Penugasan mekanik cabang pada Work Order atau item spesifik (`lead`, `assistant`, `specialist`) beserta pelacakan status dan durasi aktual pengerjaan.
7. `mechanic_work_logs` — Log kerja mekanik (`start`, `pause`, `resume`, `complete`, `progress_note`, `checklist`, `additional_finding`, `part_request`), foto bukti teknis privat, status tindak lanjut SA (`followup_status`), serta kolom unik `(tenant_id, client_draft_uuid)` untuk idempotensi sinkronisasi offline mobile.
8. Kolom `fleet_companies.approval_limit_amount` — Batas maksimum nilai persetujuan estimasi oleh PIC Fleet Manager perusahaan armada.

---

## 4. Daftar Tabel Baru pada PHASE 2C (9 Tabel + MySQL CHECK Constraint)

1. `sparepart_categories` — Hierarki kategori suku cadang per tenant (`(tenant_id, code)` unik).
2. `spareparts` — Master katalog suku cadang (`sku` unik per tenant, `barcode`, `unit`, `cost_price`, `selling_price`, `default_min_stock`).
3. `branch_inventories` — Saldo stok fisik (`qty_on_hand`), reservasi aktif (`qty_reserved`), stok minimum, lokasi rak, dan HPP rata-rata tertimbang (`average_cost`) per cabang, dilindungi konstrain `CHECK (qty_on_hand >= 0 AND qty_reserved >= 0 AND qty_on_hand >= qty_reserved)`.
4. `stock_reservations` — Kunci reservasi suku cadang per Work Order & item pekerjaan (`qty_requested`, `qty_reserved`, `qty_consumed`, `qty_returned`, `qty_released`, `status`).
5. `stock_movements` — Buku besar kartu stok *immutable append-only* (memblokir `UPDATE` dan `DELETE`) untuk 10 tipe mutasi fisik dan reservasi.
6. `stock_opnames` & `stock_opname_items` — Dokumen perhitungan fisik gudang dengan pemisahan wewenang penghitung (`counted_by`) dan penyetuju (`approved_by` Manager/Owner).
7. `stock_transfers` & `stock_transfer_items` — Dokumen pengiriman stok antar cabang 2 tahap (`in_transit` → `received` setelah dikonfirmasi cabang penerima).

---

## 5. Daftar Tabel Baru pada PHASE 2D (5 Tabel — Invoice, Alokasi DP & Pembayaran)

1. `invoices` — Dokumen tagihan resmi per Work Order (`invoice_number` unik per tenant, snapshot subtotal jasa/part/biaya tambahan/diskon/pajak, `dp_allocated_amount`, `paid_amount`, `overpayment_amount`, `balance_due`, persetujuan tempo Manager `credit_approved_by`, serta dukungan `voided` + `replaces_invoice_id` tanpa penghapusan fisik).
2. `invoice_items` — Rincian baris item snapshot invoice beserta `unit_cost_snapshot` untuk perhitungan akurat Laba Kotor Suku Cadang.
3. `payment_allocations` — Tabel penghubung alokasi otomatis maupun pelepasan (*reversal* saat void) antara `booking_payments` dan `invoices`.
4. `payments` — Transaksi pelunasan kasir (`cash`, `manual_transfer`, `qris`, `edc_card`) dengan perlindungan `Idempotency-Key`, `applied_amount`, `overpayment_amount`, dan `refunded_amount`.
5. `payment_refunds` — Pencatatan pengembalian kelebihan bayar atau refund pembayaran invoice.

---

## 6. Daftar Tabel Baru pada PHASE 2E (4 Tabel + Perluasan Otorisasi Armada)

1. `quality_controls` & `quality_control_items` — Dokumen pemeriksaan akhir Quality Control (`passed` vs `failed_rework`, `road_test_done`, `odometer_out`) sebagai syarat mutlak sebelum status `ready_for_pickup`.
2. `notifications` (`WorkshopNotification`) — Log notifikasi 6 momen operasional penting beserta tautan dinamis `https://wa.me/...` terisolasi per tenant & cabang.
3. `fleet_users` & kolom tambahan `fleet_companies` (`pic_name`, `credit_limit`, `payment_term_days`) — Manajemen hak akses granular pengguna perusahaan armada (`pic_approver`, `viewer`, `driver`) beserta batas persetujuan personal (`approval_limit`).

---

## 7. Daftar Tabel Baru pada PHASE 2G, PHASE 2H & PHASE 3 Pilot

1. `integration_outboxes` — Antrean transaksional pengiriman riwayat servis ke Aplikasi Kendaraan (`uk_outbox_tenant_idemp` untuk mencegah duplikasi pengiriman).
2. `payment_webhook_logs` & kolom `tenant_dp_settings.webhook_secret` — Log verifikasi signature HMAC-SHA256 dan deduplikasi `webhook_event_id` untuk Payment Gateway Sandbox.
3. `suppliers`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, & `goods_receipt_items` — Modul pembelian suku cadang lengkap dengan dukungan penerimaan barang bertahap (*partial receiving*) yang tertaut langsung ke `stock_movements` (`purchase_receipt`).
4. `pilot_migration_batches` — Pencatatan *checksum* SHA-256 berkas CSV, mode *dry-run* vs *committed*, daftar ID terimpor (untuk *safe rollback*), serta daftar error & pemeriksaan manual pada migrasi data Phase 3 Pilot.
