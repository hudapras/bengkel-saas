# Spesifikasi Database & Kamus Data — Bengkel Management System

Dokumen ini menjabarkan standar desain database MySQL 8.4, aturan isolasi tenant, tipe data finansial, konstrain integritas, strategi indexing untuk target performa < 2 detik, serta kamus tabel menyeluruh (35 tabel wajib PRD + 14 tabel relasional pendukung = **49 tabel**).

---

## 1. Standar Konvensi Skema Database

1. **Engine & Collation**: Seluruh tabel wajib menggunakan `InnoDB` dengan karakter set `utf8mb4` dan collation `utf8mb4_unicode_ci`, dijalankan pada mode SQL ketat (`STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`).
2. **Primary Key & Public Identifier**:
   - Primary Key internal menggunakan `BIGINT UNSIGNED AUTO_INCREMENT` (`id`) demi kecepatan join B-Tree dan efisiensi indeks sekunder InnoDB.
   - Seluruh resource yang terekspos di URL, cetakan, tautan persetujuan, maupun API publik wajib memiliki `uuid` (`CHAR(36)` / UUIDv7 berurutan waktu) berindeks `UNIQUE`.
3. **Tipe Data Mata Uang & Kuantitas**:
   - Seluruh nilai moneter Rupiah menggunakan `DECIMAL(15, 2)` (tidak pernah menggunakan `FLOAT` atau `DOUBLE` untuk menghindari galat pembulatan pajak/diskon).
   - Seluruh kuantitas barang (termasuk oli literan/desimal) menggunakan `DECIMAL(12, 2)`.
   - Angka odometer menggunakan `BIGINT UNSIGNED`.
4. **Isolasi Multi-Tenant & Multi-Branch**:
   - Seluruh tabel bisnis wajib memiliki `tenant_id BIGINT UNSIGNED NOT NULL` dengan `FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`.
   - Seluruh tabel operasional cabang wajib memiliki `branch_id BIGINT UNSIGNED NOT NULL` dengan `FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT`.
   - Seluruh `UNIQUE` bisnis (seperti `sku`, `wo_number`, `invoice_number`, `booking_number`, `po_number`, `customer_code`) menggunakan komposit unik `(tenant_id, <kolom_nomor>)` sehingga nomor urut antar-bengkel tidak saling berbenturan.
5. **Kebijakan Penghapusan (Soft Delete vs Immutable Ledger)**:
   - Master data (`tenants`, `branches`, `users`, `customers`, `fleet_companies`, `vehicles`, `spareparts`, `suppliers`, `vehicle_services`) menggunakan `softDeletes()` (`deleted_at`).
   - Buku besar transaksi & jejak audit (`invoices`, `invoice_items`, `payments`, `stock_movements`, `estimate_versions`, `estimate_approvals`, `work_order_status_histories`, `audit_logs`) bersifat **Immutable / Append-Only** (tidak boleh di-hard-delete; koreksi dilakukan melalui entri pembalik / status `voided`).

---

## 1A. Tabel Aktual Terimplementasi pada PHASE 1 (Foundation)

Seluruh migrasi Phase 1 di bawah ini dapat dijalankan dari database MySQL kosong (`php artisan migrate:fresh --seed`):

| No | Tabel | Migrasi | Fungsi pada Phase 1 |
| :-: | :--- | :--- | :--- |
| 1 | `tenants` | `0000_01_01_000001` | Master bengkel (`uuid`, `code`, `name`, `slug`, `business_name`, `owner_name`, `status`: `pending/active/suspended/expired`, `trial_started_at`, `trial_ends_at`). |
| 2 | `branches` | `0000_01_01_000001` | Cabang bengkel (`branch_code` unik per tenant, `is_default`, `timezone`, `slot_capacity_per_hour`, `status`). |
| 3 | `users` | `0001_01_01_000000` | Pengguna platform (`tenant_id = NULL`) & staf/pelanggan tenant (`default_branch_id`, `customer_id`, `fleet_company_id`, `status`, `last_login_at`). |
| 4 | `branch_user` | `0001_01_01_000000` | Penugasan multi-cabang pengguna (`tenant_id`, `branch_id`, `user_id`, `is_primary`). |
| 5 | `password_reset_tokens` & `sessions` | `0001_01_01_000000` | Pemulihan kata sandi dan manajemen sesi web. |
| 6 | `cache` & `jobs` | `0001_01_01_000001/2` | Penyimpanan cache dan antrean proses asinkron (retry integrasi, email). |
| 7 | `personal_access_tokens` | `2026_11_28_102847` | Token autentikasi REST API Laravel Sanctum. |
| 8 | `permissions`, `roles`, `permission_role`, `role_user` | `2026_11_28_110001` | RBAC granular dengan pemisahan ketat `scope = platform` vs `scope = tenant`. |
| 9 | `user_invitations` | `2026_11_28_110001` | Undangan pengguna dengan `token_hash` SHA-256 dan `expires_at`. |
| 10 | `subscription_plans`, `subscriptions`, `subscription_branch_items` | `2026_11_28_110002` | Fondasi paket langganan, aktivasi manual Super Admin, & status langganan per cabang. |
| 11 | `vehicle_types`, `tenant_vehicle_types`, `vehicle_services` | `2026_11_28_110003` | Master `Mobil/Motor/Truk`, pengaturan terisolasi per tenant, interval pengingat, checklist, & katalog jasa. |
| 12 | `fleet_companies`, `customers`, `vehicles`, `customer_vehicle_histories` | `2026_11_28_110004` | Master pelanggan (`individual/company`), master kendaraan (`plate_number`, `vin`, `production_year`, `external_vehicle_id`, penanda verifikasi odometer), & riwayat kepemilikan. |
| 13 | `audit_logs`, `integration_events`, `tenant_files` | `2026_11_28_110005` | Log audit immutable, log event & retry fondasi integrasi kendaraan, serta registri berkas privat tenant. |

---

## 2. Daftar Lengkap Tabel Rencana Keseluruhan Sistem (Phase 1 s.d. Phase 5)

### A. Modul Platform, Tenant, Cabang & Langganan
| No | Nama Tabel | Tenant Scope | Branch Scope | Deskripsi & Konstrain Kunci |
| :-: | :--- | :---: | :---: | :--- |
| 1 | `tenants` | Root | - | Master bengkel SaaS (`uuid` UK, `slug` UK, `code` UK, `tax_percentage`, `status`, `trial_ends_at`, `vehicle_integration_enabled`, `settings` JSON). |
| 2 | `branches` | Wajib | Root | Cabang bengkel (`(tenant_id, code)` UK, `slot_capacity_per_hour`, `default_dp_required`, `default_dp_type`, `default_dp_value`, `subscription_status`, `is_main_branch`). |
| 3 | `subscription_plans` | Platform | - | Paket langganan SaaS (`code` UK, `billing_cycle`, `base_price`, `price_per_additional_branch`, `included_branches`, `trial_days`, `features` JSON). |
| 4 | `subscriptions` | Wajib | - | Langganan aktif/riwayat tenant (`tenant_id`, `subscription_plan_id`, `status`, `trial_starts_at`, `trial_ends_at`, `starts_at`, `ends_at`, `activated_by` FK `users`, `activation_notes`). |
| 5 | `branch_subscriptions` | Wajib | Wajib | Status langganan spesifik per cabang (`(subscription_id, branch_id)` UK, `status`: `trial`, `active`, `suspended`, `expired`, `starts_at`, `ends_at`). |

### B. Modul Autentikasi, Pengguna, RBAC & Audit
| No | Nama Tabel | Tenant Scope | Branch Scope | Deskripsi & Konstrain Kunci |
| :-: | :--- | :---: | :---: | :--- |
| 6 | `users` | Nullable* | Default | Pengguna sistem (*`tenant_id` hanya `NULL` untuk `super_admin` platform*). Menyimpan `default_branch_id`, `customer_id` opsional, `pdp_consent_at`, `is_active`. |
| 7 | `branch_user` | Wajib | Wajib | Pivot penugasan akses cabang pengguna (`(branch_id, user_id)` UK, `is_primary`). |
| 8 | `user_invitations` | Wajib | Opsional | Undangan pengguna baru via email/tautan token (`token_hash` UK, `role_id`, `expires_at`, `accepted_at`). |
| 9 | `roles` | Nullable* | - | Definisi role sistem & kustom per tenant (`(tenant_id, name, guard_name)` UK). |
| 10 | `permissions` | Platform | - | Daftar hak akses granular per modul (`name` UK, `module`, `display_name`). |
| 11 | `role_has_permissions` | - | - | Pivot pemetaan permission ke role (`(permission_id, role_id)` PK). |
| 12 | `model_has_roles` | Nullable* | - | Pivot penugasan role pengguna berbasis `tenant_id` (Spatie Teams). |
| 13 | `model_has_permissions` | Nullable* | - | Override permission spesifik per pengguna berbasis `tenant_id`. |
| 14 | `personal_access_tokens` | Implisit | Opsional | Token API Laravel Sanctum untuk Flutter mobile & integrasi (dilengkapi `abilities`, `expires_at`, `last_used_at`). |
| 15 | `audit_logs` | Nullable* | Opsional | Jejak audit immutable (`actor_id`, `actor_role`, `event`, `module`, `auditable_type`, `auditable_id`, `old_values` JSON, `new_values` JSON, `reason`, `ip_address`, `user_agent`). |

### C. Modul Pelanggan, Armada (Fleet) & Kendaraan
| No | Nama Tabel | Tenant Scope | Branch Scope | Deskripsi & Konstrain Kunci |
| :-: | :--- | :---: | :---: | :--- |
| 16 | `customers` | Wajib | Opsional | Master pelanggan pribadi & kontak armada (`(tenant_id, customer_code)` UK; indeks `(tenant_id, phone)`, `(tenant_id, name)`; `external_owner_id`, `pdp_consent_at`). |
| 17 | `fleet_companies` | Wajib | - | Master perusahaan armada (`(tenant_id, code)` UK, `npwp`, `credit_limit`, `payment_term_days`, `requires_pic_approval`). |
| 18 | `fleet_users` | Wajib | - | Pemetaan pengguna perusahaan armada (`(fleet_company_id, user_id)` UK, `fleet_role`: `pic_approver`/`viewer`/`driver`, `can_approve_estimate`, `approval_limit`). |
| 19 | `vehicle_types` | Nullable* | - | Jenis kendaraan (`mobil`, `motor`, `truk` bawaan sistem + kustom tenant; `default_checklist_template` JSON). |
| 20 | `vehicles` | Wajib | - | Master kendaraan (`uuid` UK, `(tenant_id, external_vehicle_id)` UK nullable; indeks cepat `(tenant_id, license_plate)` dan `(tenant_id, vin)`; `current_odometer`, `sync_source`, `last_synced_at`). |
| 21 | `customer_vehicle_histories` | Wajib | - | Riwayat perubahan kepemilikan atau pergantian plat nomor kendaraan tanpa mengubah `vehicles.id`. |
| 22 | `vehicle_services` | Wajib | - | Master katalog jasa servis bengkel (`(tenant_id, code)` UK, `vehicle_type_id`, `standard_duration_minutes`, `base_price`, `is_taxable`). |
| 23 | `vehicle_service_records` | Wajib | Opsional | Indeks riwayat servis terpadu kendaraan (baik dari WO internal maupun sinkronisasi aplikasi kendaraan eksternal). |

### D. Modul Booking, Check-in, Inspeksi, Work Order, Estimasi & Mekanik
| No | Nama Tabel | Tenant Scope | Branch Scope | Deskripsi & Konstrain Kunci |
| :-: | :--- | :---: | :---: | :--- |
| 24 | `bookings` | Wajib | Wajib | Transaksi booking online/offline/walk-in (`(tenant_id, booking_number)` UK; indeks `(branch_id, scheduled_date, status)`; pengaturan & status DP). |
| 25 | `booking_payments` | Wajib | Wajib | Pembayaran DP booking & transaksi payment gateway (`idempotency_key` UK, `provider_transaction_id`, `status`, `allocated_to_invoice_id`, `allocated_amount`). |
| 26 | `work_orders` | Wajib | Wajib | Tabel induk transaksi operasional (`(tenant_id, wo_number)` UK; 9 status resmi; `odometer_in`, `odometer_out`, `customer_complaint`, `advisor_notes`, `qc_passed`, `handover_at`, `completed_at`). |
| 27 | `work_order_status_histories` | Wajib | Wajib | Riwayat setiap perpindahan status WO (`from_status`, `to_status`, `changed_by`, `notes`, `created_at`). |
| 28 | `work_order_items` | Wajib | Wajib | Rincian pekerjaan jasa, suku cadang, dan biaya tambahan pada WO (`item_type`, `qty`, `unit_price`, `unit_cost_snapshot`, `discount_amount`, `tax_amount`, `total_amount`, `approval_status`, `execution_status`). |
| 29 | `inspections` | Wajib | Wajib | Pemeriksaan kondisi kendaraan saat check-in & QC (`inspection_stage`, `checklist_results` JSON, `exterior_condition`, `interior_condition`, `client_draft_uuid`). |
| 30 | `inspection_photos` | Wajib | Wajib | Foto dokumentasi check-in, kerusakan, pengerjaan mekanik, dan pasca-servis (`category`, `file_path` privat, `uploaded_by`, `client_draft_uuid`). |
| 31 | `estimates` | Wajib | Wajib | Dokumen induk estimasi WO (`(tenant_id, estimate_number)` UK, `work_order_id` UK, `current_version_id`, `approved_version_id`, `status`). |
| 32 | `estimate_versions` | Wajib | Wajib | Snapshot ber-versi dari estimasi (`(estimate_id, version_number)` UK, `previous_version_id`, `items_snapshot` JSON, rincian subtotal/diskon/pajak/total, hash tautan & OTP persetujuan). |
| 33 | `estimate_approvals` | Wajib | Wajib | Bukti legal persetujuan/penolakan per versi estimasi (`estimate_version_id`, `decision`, `approver_type`, `fleet_user_id`, `approver_name`, `approval_channel`, `otp_verified_at`, `decided_at`, `ip_address`). |
| 34 | `mechanic_assignments` | Wajib | Wajib | Penugasan mekanik pada WO (`work_order_id`, `mechanic_id`, `role`, `status`, `started_at`, `finished_at`, `actual_minutes`). |
| 35 | `mechanic_logs` | Wajib | Wajib | Catatan waktu mulai/jeda/selesai, catatan kerja, foto kerja, dan permintaan suku cadang mekanik (`(tenant_id, client_draft_uuid)` UK untuk sinkronisasi offline mobile). |

### E. Modul Suku Cadang, Inventori, Transfer Cabang & Pembelian (PO)
| No | Nama Tabel | Tenant Scope | Branch Scope | Deskripsi & Konstrain Kunci |
| :-: | :--- | :---: | :---: | :--- |
| 36 | `sparepart_categories` | Wajib | - | Kategori hierarkis suku cadang (`(tenant_id, code)` UK, `parent_id`). |
| 37 | `spareparts` | Wajib | - | Master suku cadang (`(tenant_id, sku)` UK; indeks `(tenant_id, barcode)`; `cost_price`, `selling_price`, `default_min_stock`, `unit`). |
| 38 | `branch_stocks` | Wajib | Wajib | Saldo stok per cabang (`(branch_id, sparepart_id)` UK; **MySQL CHECK**: `qty_on_hand >= 0`, `qty_reserved >= 0`, `qty_on_hand >= qty_reserved`; `min_stock`, `average_cost`). |
| 39 | `stock_reservations` | Wajib | Wajib | Kunci reservasi stok setelah estimasi disetujui (`work_order_id`, `work_order_item_id`, `sparepart_id`, `qty_reserved`, `qty_consumed`, `qty_released`, `status`). |
| 40 | `stock_movements` | Wajib | Wajib | Buku besar mutasi stok append-only (`movement_type`, `reference_type`, `reference_id`, `qty_change`, `qty_before`, `qty_after`, `unit_cost`, `performed_by`). |
| 41 | `stock_transfers` | Wajib | Lintas Cabang | Header transfer stok antar cabang (`(tenant_id, transfer_number)` UK, `from_branch_id`, `to_branch_id`, `status`, `dispatched_by`, `received_by` wajib konfirmasi penerima). |
| 42 | `stock_transfer_items` | Wajib | - | Detail barang yang ditransfer (`stock_transfer_id`, `sparepart_id`, `qty_requested`, `qty_dispatched`, `qty_received`, `unit_cost`). |
| 43 | `stock_opnames` | Wajib | Wajib | Dokumen perhitungan fisik stok gudang (`(tenant_id, opname_number)` UK, `status`, `approved_by` Manager). |
| 44 | `stock_opname_items` | Wajib | Wajib | Rincian selisih fisik vs sistem pada stock opname (`system_qty`, `physical_qty`, `variance_qty`, `notes`). |
| 45 | `suppliers` | Wajib | - | Master pemasok suku cadang (`(tenant_id, code)` UK, `payment_term_days`). |
| 46 | `purchase_orders` | Wajib | Wajib | Dokumen pesanan pembelian ke pemasok (`(tenant_id, po_number)` UK, `supplier_id`, `status`, `grand_total`). |
| 47 | `purchase_order_items` | Wajib | Wajib | Rincian suku cadang pada PO (`qty_ordered`, `qty_received`, `unit_cost`, `total_cost`). |
| 48 | `goods_receipts` & `goods_receipt_items` | Wajib | Wajib | Bukti penerimaan barang PO bertahap/penuh (`grn_number`, nomor surat jalan pemasok, pic gudang penerima) yang memicu kenaikan stok `purchase_receive`. *(Dihitung sebagai pasangan header-detail penerimaan PO).* |

### F. Modul Invoice, Pembayaran, Refund, Notifikasi & Integrasi
| No | Nama Tabel | Tenant Scope | Branch Scope | Deskripsi & Konstrain Kunci |
| :-: | :--- | :---: | :---: | :--- |
| 49 | `invoices` | Wajib | Wajib | Tagihan resmi WO (`(tenant_id, invoice_number)` UK, `replaces_invoice_id`, `status`, `payment_term_type`, `credit_approved_by`, `grand_total`, `dp_applied_amount`, `paid_amount`, `balance_due`, `void_reason`). **Dilarang dihapus setelah diterbitkan.** |
| 50 | `invoice_items` | Wajib | Wajib | Baris item tagihan beserta `unit_cost_snapshot` untuk akurasi Laporan Laba Kotor Suku Cadang. |
| 51 | `payments` | Wajib | Wajib | Pencatatan pelunasan tunai, transfer, cicilan sebagian, maupun alokasi DP (`idempotency_key` UK, `invoice_id`, `booking_payment_id`, `amount`, `received_by`). |
| 52 | `refunds` | Wajib | Wajib | Pengembalian dana DP booking atau kelebihan pembayaran (`refundable_type`, `refundable_id`, `amount`, `status`, `approved_by`). |
| 53 | `notifications` | Wajib | Opsional | Log notifikasi sistem & generator tautan WhatsApp manual/otomatis (`event_type`, `channel`, `whatsapp_url`, `status`). |
| 54 | `integration_events` | Wajib | Opsional | Antrean & log sinkronisasi event Aplikasi Kendaraan dan Webhook (`event_uuid` UK, `direction`, `event_type`, `payload` JSON, `status`, `attempts`, `next_retry_at`). |
| 55 | `tenant_integrations` & `tenant_payment_gateways` | Wajib | Opsional | Konfigurasi opsional per bengkel untuk OAuth2 Aplikasi Kendaraan & kredensial terenkripsi Payment Gateway. |

---

## 3. Strategi Indexing Kritis (Target P95 < 2 Detik)

Seluruh query operasional berfrekuensi tinggi didukung oleh indeks komposit dengan urutan selektivitas optimal:

1. **Pencarian Cepat Kendaraan & Pelanggan (< 100ms)**:
   - `vehicles`: `INDEX idx_vehicles_tenant_plate (tenant_id, license_plate)`, `INDEX idx_vehicles_tenant_vin (tenant_id, vin)`, `UNIQUE uk_vehicles_tenant_ext (tenant_id, external_vehicle_id)`
   - `customers`: `INDEX idx_customers_tenant_phone (tenant_id, phone)`, `INDEX idx_customers_tenant_name (tenant_id, name)`
2. **Papan Kontrol Operasional Cabang (Kanban / Tabel WO & Booking)**:
   - `work_orders`: `INDEX idx_wo_branch_status_date (tenant_id, branch_id, status, checked_in_at DESC)`, `INDEX idx_wo_vehicle_history (tenant_id, vehicle_id, created_at DESC)`
   - `bookings`: `INDEX idx_bookings_slot (tenant_id, branch_id, scheduled_date, slot_start_time, status)`
   - `mechanic_assignments`: `INDEX idx_mech_tasks (tenant_id, mechanic_id, status, created_at DESC)`
3. **Inventori & Peringatan Stok Minimum**:
   - `spareparts`: `UNIQUE uk_spareparts_sku (tenant_id, sku)`, `INDEX idx_spareparts_barcode (tenant_id, barcode)`
   - `branch_stocks`: `UNIQUE uk_branch_sparepart (branch_id, sparepart_id)`, `INDEX idx_low_stock (tenant_id, branch_id, qty_on_hand, min_stock)`
   - `stock_movements`: `INDEX idx_movements_ledger (tenant_id, branch_id, sparepart_id, created_at DESC)`
4. **Laporan Keuangan, Piutang & Produktivitas**:
   - `invoices`: `INDEX idx_invoices_reporting (tenant_id, branch_id, status, issued_at)`, `INDEX idx_invoices_receivables (tenant_id, branch_id, balance_due, due_date)`
   - `payments`: `INDEX idx_payments_period (tenant_id, branch_id, status, paid_at)`

---

## 4. Transaksi Database & Pencegahan Race Condition

Seluruh mutasi kritikal wajib dibungkus dalam `DB::transaction()` disertai `lockForUpdate()`:
- **Kapasitas Slot Booking**: Mengunci kuota slot cabang pada tanggal & jam terkait sebelum mengonfirmasi booking agar tidak terjadi *overbooking*.
- **Penomoran Dokumen Berurutan (`WO`, `INV`, `BK`, `PO`, `TRF`)**: Menggunakan tabel penghitung atomik `document_sequences` (`tenant_id`, `branch_id`, `doc_type`, `period`, `last_number`) dengan `SELECT ... FOR UPDATE` sehingga bebas duplikasi nomor saat transaksi bersamaan.
- **Reservasi, Pengeluaran, & Transfer Stok**: Mengunci baris `branch_stocks` dalam urutan `sparepart_id ASC` (mencegah *deadlock*) sebelum mengubah `qty_reserved` atau `qty_on_hand`.
- **Pembayaran & Alokasi DP**: Mengunci baris `invoices` dan `booking_payments` serta memvalidasi `idempotency_key` agar klik ganda kasir atau pengiriman ulang webhook tidak pernah mencatat pembayaran ganda.
