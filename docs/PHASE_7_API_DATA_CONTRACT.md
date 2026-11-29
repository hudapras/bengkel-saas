# PHASE 7 — API & DATA CONTRACT (V2 DATA & AUTOMATION)
## Bengkel Management System (BMS SaaS)

Semua endpoint Phase 7 berada di bawah `/api/v1/v2/*`, dilindungi `auth:sanctum` + `tenant.context` + `tenant.user` + **Feature Flag per tenant** (`tenant_feature_flags`).

| Modul | Feature Flag | Endpoint | Method | Ringkasan Kontrak & Guard |
|---|---|---|---|---|
| **V2-12 Perkiraan Stok** | `v2_stock_forecast` | `/api/v1/v2/stock-forecast` | `GET` | Query: `branch_id`, `window_days`, `lead_time_days`, `review_period_days`, `safety_factor`. Output: `auto_create_po: false`, `recommendations[]` (confidence + penjelasan periode). |
| **V2-12 Evaluasi Akurasi** | `v2_stock_forecast` | `/api/v1/v2/stock-forecast/accuracy` | `GET` | Query: `branch_id`, `train_days`, `holdout_days`. Output: `forecast_metrics` vs `static_min_stock_metrics` (`mae`, `stockout_items`, `overstock_total_qty`, `honest_verdict`). |
| **V2-13 Analisis Armada** | `v2_fleet_analytics` | `/api/v1/v2/fleet-companies/{fleetCompany}/analytics` | `GET` | Query: `fleet_division_id`, `branch_id`, `date_from`, `date_to`. Identitas stabil `vehicle_id`/`vehicle_uuid`; downtime `null` + flag `data_incomplete` bila timestamp tidak lengkap. |
| **V2-14 Bantuan AI** | `v2_ai_assistant` | `/api/v1/v2/work-orders/{workOrder}/ai-advisory` | `POST` | Output baca-saja berlabel `SARAN AI`, `auto_mutation_allowed: false`, konteks bebas PII. |
| **V2-14 Feedback AI** | `v2_ai_assistant` | `/api/v1/v2/ai-advisories/{suggestion}/feedback` | `POST` | Body: `feedback_status` (`accepted`/`rejected`/`corrected`), `feedback_notes` (wajib saat `corrected`). |
| **V2-16 Mapping SKU Pemasok** | `v2_supplier_integration` | `/api/v1/v2/suppliers/{supplier}/sku-mappings` | `POST` | Body: `sparepart_id`, `supplier_sku`, `supplier_unit`, `conversion_factor`, `supplier_unit_price`. |
| **V2-16 Sinkron PO Pemasok** | `v2_supplier_integration` | `/api/v1/v2/purchase-orders/{purchaseOrder}/supplier-sync` | `POST` | Hanya menerima PO `approved`/`ordered`; idempoten via `idempotency_key`; tidak menambah stok. |
| **V2-16 Rekonsiliasi Pemasok** | `v2_supplier_integration` | `/api/v1/v2/supplier-order-syncs/{sync}/reconcile` | `POST` | Membandingkan `local_po_status_snapshot` vs `supplier_status` (`matched` / `mismatch`). |
