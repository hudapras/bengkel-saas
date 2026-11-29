# Entity Relationship Diagram (ERD) — Bengkel Management System

Dokumen ini menyajikan diagram relasi entitas (ERD) untuk seluruh skema database **Bengkel Management System** menggunakan sintaks Mermaid yang terbagi ke dalam diagram ikhtisar menyeluruh dan 4 sub-domain terperinci agar mudah dibaca dan diaudit.

> [!IMPORTANT]
> **Aturan Kunci Relasi & Isolasi Tenant**
> 1. Seluruh tabel bisnis wajib memiliki kolom `tenant_id` (`FK -> tenants.id`), kecuali tabel level platform murni (`tenants`, `subscription_plans`, `permissions`).
> 2. Seluruh tabel transaksi operasional cabang wajib memiliki kolom `branch_id` (`FK -> branches.id`).
> 3. Kendaraan menggunakan `vehicles.id` (internal PK) + `vehicles.uuid` (publik) + `vehicles.external_vehicle_id` (integrasi permanen), **bukan** `license_plate` sebagai primary key.

---

## 1. ERD Domain 1: Platform, Tenant, Cabang, Langganan & Pengguna (RBAC)

```mermaid
erDiagram
    subscription_plans ||--o{ subscriptions : "digunakan oleh"
    tenants ||--o{ subscriptions : "memiliki"
    tenants ||--o{ branches : "memiliki banyak cabang"
    subscriptions ||--o{ subscription_branch_items : "mencakup status cabang"
    branches ||--o{ subscription_branch_items : "memiliki status langganan"
    tenants ||--o{ users : "menaungi pengguna"
    branches ||--o{ branch_user : "ditugaskan ke"
    users ||--o{ branch_user : "mengakses cabang"
    tenants ||--o{ user_invitations : "mengundang"
    tenants ||--o{ roles : "mengonfigurasi role"
    roles ||--o{ role_has_permissions : "memiliki"
    permissions ||--o{ role_has_permissions : "diberikan ke"
    users ||--o{ model_has_roles : "memegang role"
    roles ||--o{ model_has_roles : "dipegang oleh"
    tenants ||--o{ audit_logs : "mencatat audit"
    users ||--o{ audit_logs : "dilakukan oleh"

    tenants {
        bigint id PK
        char uuid UK
        varchar code UK
        varchar name
        varchar slug UK
        decimal tax_percentage
        varchar status
        timestamp trial_ends_at
        boolean vehicle_integration_enabled
    }

    branches {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        varchar code
        varchar name
        int slot_capacity_per_hour
        boolean default_dp_required
        varchar subscription_status
        boolean is_active
    }

    subscription_plans {
        bigint id PK
        varchar code UK
        varchar name
        varchar billing_cycle
        decimal base_price
        decimal price_per_additional_branch
        int included_branches
        int trial_days
    }

    subscriptions {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint subscription_plan_id FK
        varchar status
        timestamp starts_at
        timestamp ends_at
        bigint activated_by FK
    }

    subscription_branch_items {
        bigint id PK
        bigint tenant_id FK
        bigint subscription_id FK
        bigint branch_id FK
        varchar status
        timestamp ends_at
    }

    users {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint default_branch_id FK
        bigint customer_id FK
        varchar name
        varchar email
        varchar phone
        boolean is_active
        timestamp pdp_consent_at
    }

    branch_user {
        bigint id PK
        bigint tenant_id FK
        bigint branch_id FK
        bigint user_id FK
        boolean is_primary
    }

    roles {
        bigint id PK
        bigint tenant_id FK
        varchar name
        varchar display_name
        boolean is_system
    }

    permissions {
        bigint id PK
        varchar name UK
        varchar module
        varchar display_name
    }
```

---

## 2. ERD Domain 2: Pelanggan, Armada (Fleet), Kendaraan & Booking

```mermaid
erDiagram
    tenants ||--o{ customers : "memiliki"
    tenants ||--o{ fleet_companies : "melayani perusahaan"
    fleet_companies ||--o{ fleet_users : "memiliki PIC & pengemudi"
    users ||--o{ fleet_users : "terhubung sebagai"
    fleet_companies ||--o{ customers : "menaungi kontak"
    vehicle_types ||--o{ vehicles : "mengklasifikasikan"
    customers ||--o{ vehicles : "memiliki kendaraan"
    fleet_companies ||--o{ vehicles : "memiliki armada"
    vehicles ||--o{ customer_vehicle_histories : "mencatat riwayat kepemilikan/plat"
    vehicle_types ||--o{ vehicle_services : "memiliki katalog jasa"
    vehicles ||--o{ vehicle_service_records : "memiliki riwayat servis"
    branches ||--o{ bookings : "menerima jadwal"
    customers ||--o{ bookings : "membuat"
    vehicles ||--o{ bookings : "dijadwalkan"
    bookings ||--o{ booking_payments : "memiliki pembayaran DP"

    customers {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        varchar customer_code
        varchar customer_type
        bigint fleet_company_id FK
        varchar external_owner_id
        varchar name
        varchar phone
        varchar email
    }

    fleet_companies {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        varchar code
        varchar name
        decimal credit_limit
        int payment_term_days
        boolean requires_pic_approval
    }

    fleet_users {
        bigint id PK
        bigint tenant_id FK
        bigint fleet_company_id FK
        bigint user_id FK
        varchar fleet_role
        boolean can_approve_estimate
        decimal approval_limit
    }

    vehicle_types {
        bigint id PK
        bigint tenant_id FK
        varchar code
        varchar name
        json default_checklist_template
    }

    vehicles {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        varchar external_vehicle_id
        bigint customer_id FK
        bigint fleet_company_id FK
        bigint vehicle_type_id FK
        varchar license_plate
        varchar vin
        varchar brand
        varchar model
        smallint manufacture_year
        bigint current_odometer
    }

    vehicle_services {
        bigint id PK
        bigint tenant_id FK
        bigint vehicle_type_id FK
        varchar code
        varchar name
        int standard_duration_minutes
        decimal base_price
    }

    bookings {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar booking_number
        varchar booking_source
        bigint customer_id FK
        bigint vehicle_id FK
        date scheduled_date
        time slot_start_time
        varchar status
        boolean dp_required
        decimal dp_amount
        varchar dp_payment_status
    }

    booking_payments {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint booking_id FK
        varchar gateway_provider
        decimal amount
        varchar status
        varchar provider_transaction_id
        varchar idempotency_key UK
        bigint allocated_to_invoice_id FK
    }
```

---

## 3. ERD Domain 3: Check-in, Inspeksi, Work Order, Estimasi & Mekanik

```mermaid
erDiagram
    bookings ||--o| work_orders : "dikonversi saat check-in"
    vehicles ||--o{ work_orders : "diservis dalam"
    customers ||--o{ work_orders : "ditagihkan ke"
    branches ||--o{ work_orders : "dikerjakan di"
    work_orders ||--o{ work_order_items : "memuat jasa & part"
    work_orders ||--o{ work_order_status_histories : "mencatat jejak status"
    work_orders ||--o{ inspections : "diperiksa melalui"
    inspections ||--o{ inspection_photos : "mendokumentasikan foto"
    work_orders ||--o{ inspection_photos : "menyimpan foto kendaraan/kerja"
    work_orders ||--|| estimates : "memiliki dokumen estimasi"
    estimates ||--o{ estimate_versions : "memiliki riwayat versi"
    estimate_versions ||--o{ estimate_approvals : "diputuskan melalui"
    fleet_users ||--o{ estimate_approvals : "disetujui PIC armada"
    work_orders ||--o{ mechanic_assignments : "ditugaskan ke mekanik"
    mechanic_assignments ||--o{ mechanic_logs : "mencatat waktu, catatan & part request"

    work_orders {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar wo_number
        bigint booking_id FK
        bigint customer_id FK
        bigint fleet_company_id FK
        bigint vehicle_id FK
        bigint service_advisor_id FK
        varchar status
        bigint odometer_in
        bigint odometer_out
        text customer_complaint
        timestamp checked_in_at
        timestamp handover_at
        timestamp completed_at
    }

    work_order_items {
        bigint id PK
        bigint tenant_id FK
        bigint branch_id FK
        bigint work_order_id FK
        bigint estimate_version_id FK
        varchar item_type
        bigint vehicle_service_id FK
        bigint sparepart_id FK
        decimal qty
        decimal unit_price
        decimal unit_cost_snapshot
        decimal total_amount
        varchar approval_status
        varchar execution_status
    }

    estimates {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint work_order_id FK
        varchar estimate_number
        bigint current_version_id FK
        bigint approved_version_id FK
        varchar status
    }

    estimate_versions {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint estimate_id FK
        int version_number
        bigint previous_version_id FK
        decimal services_subtotal
        decimal spareparts_subtotal
        decimal discount_total
        decimal tax_total
        decimal grand_total
        json items_snapshot
        varchar status
    }

    estimate_approvals {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint estimate_version_id FK
        bigint work_order_id FK
        varchar decision
        varchar approver_type
        bigint fleet_user_id FK
        varchar approver_name
        varchar approval_channel
        timestamp decided_at
    }

    inspections {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint work_order_id FK
        varchar inspection_stage
        bigint inspector_id FK
        json checklist_results
        timestamp inspected_at
    }

    inspection_photos {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint inspection_id FK
        bigint work_order_id FK
        varchar category
        varchar file_path
    }

    mechanic_assignments {
        bigint id PK
        bigint tenant_id FK
        bigint branch_id FK
        bigint work_order_id FK
        bigint mechanic_id FK
        varchar role
        varchar status
        timestamp started_at
        timestamp finished_at
    }

    mechanic_logs {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint mechanic_assignment_id FK
        bigint mechanic_id FK
        varchar log_type
        int duration_minutes
        text notes
        varchar client_draft_uuid
    }
```

---

## 4. ERD Domain 4: Inventori, Pembelian (PO), Transfer Cabang, Invoice, Pembayaran & Integrasi

```mermaid
erDiagram
    sparepart_categories ||--o{ spareparts : "mengelompokkan"
    spareparts ||--o{ branch_stocks : "tersimpan per cabang"
    branches ||--o{ branch_stocks : "menyimpan stok"
    work_orders ||--o{ stock_reservations : "mereservasi stok"
    spareparts ||--o{ stock_reservations : "direservasi"
    spareparts ||--o{ stock_movements : "tercatat di buku mutasi"
    suppliers ||--o{ purchase_orders : "memasok"
    purchase_orders ||--o{ purchase_order_items : "memuat barang PO"
    purchase_orders ||--o{ goods_receipts : "diterima melalui GRN"
    goods_receipts ||--o{ goods_receipt_items : "merinci barang diterima"
    branches ||--o{ stock_transfers : "mengirim/menerima transfer"
    stock_transfers ||--o{ stock_transfer_items : "memuat item transfer"
    branches ||--o{ stock_opnames : "melakukan opname"
    stock_opnames ||--o{ stock_opname_items : "menyesuaikan selisih"
    work_orders ||--o{ invoices : "ditagihkan melalui"
    invoices ||--o| invoices : "menggantikan invoice batal (replaces)"
    invoices ||--o{ invoice_items : "merinci tagihan"
    invoices ||--o{ payments : "dilunasi dengan"
    booking_payments ||--o{ payments : "dialokasikan ke invoice"
    payments ||--o{ refunds : "dikembalikan dananya"
    booking_payments ||--o{ refunds : "direfund DP"
    tenants ||--o{ notifications : "mengirim notifikasi"
    tenants ||--o{ integration_events : "menyinkronkan event"

    spareparts {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint sparepart_category_id FK
        varchar sku
        varchar barcode
        varchar name
        decimal cost_price
        decimal selling_price
        decimal default_min_stock
    }

    branch_stocks {
        bigint id PK
        bigint tenant_id FK
        bigint branch_id FK
        bigint sparepart_id FK
        decimal qty_on_hand
        decimal qty_reserved
        decimal min_stock
        decimal average_cost
    }

    stock_reservations {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint work_order_id FK
        bigint work_order_item_id FK
        bigint sparepart_id FK
        decimal qty_reserved
        decimal qty_consumed
        varchar status
    }

    stock_movements {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint sparepart_id FK
        varchar movement_type
        varchar reference_type
        bigint reference_id
        decimal qty_change
        decimal qty_before
        decimal qty_after
    }

    stock_transfers {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        varchar transfer_number
        bigint from_branch_id FK
        bigint to_branch_id FK
        varchar status
        bigint dispatched_by FK
        bigint received_by FK
    }

    purchase_orders {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint supplier_id FK
        varchar po_number
        varchar status
        decimal grand_total
    }

    invoices {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar invoice_number
        bigint work_order_id FK
        bigint replaces_invoice_id FK
        varchar status
        varchar payment_term_type
        bigint credit_approved_by FK
        decimal grand_total
        decimal dp_applied_amount
        decimal paid_amount
        decimal balance_due
        text void_reason
    }

    payments {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        bigint invoice_id FK
        bigint booking_payment_id FK
        varchar payment_method
        decimal amount
        varchar idempotency_key UK
    }

    refunds {
        bigint id PK
        char uuid UK
        bigint tenant_id FK
        bigint branch_id FK
        varchar refundable_type
        bigint refundable_id
        decimal amount
        varchar status
    }

    integration_events {
        bigint id PK
        char uuid UK
        varchar event_uuid UK
        bigint tenant_id FK
        varchar integration_name
        varchar direction
        varchar event_type
        varchar status
        smallint attempts
    }
```
