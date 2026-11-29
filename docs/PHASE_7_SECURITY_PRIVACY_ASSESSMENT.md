# PHASE 7 — SECURITY & PRIVACY ASSESSMENT
## Bengkel Management System (BMS SaaS)

---

## 1. Isolasi Tenant, Cabang, & Feature Flag

- **Feature Toggle Fail-Closed**: Seluruh fitur Phase 7 (`v2_stock_forecast`, `v2_fleet_analytics`, `v2_ai_assistant`, `v2_supplier_integration`) bernilai **`false` (nonaktif)** secara default hingga diaktifkan eksplisit per tenant oleh Super Admin melalui `FeatureFlagService`.
- **Tenant & Branch Isolation**:
  - `ai_assistant_suggestions`, `supplier_sku_mappings`, dan `supplier_order_syncs` menggunakan `BelongsToTenant` (`TenantScope`) sehingga akses lintas tenant otomatis diblokir (`404`/`403`).
  - `StockForecastService`, `FleetAnalyticsService`, `AiAssistantService`, dan `SupplierIntegrationService` memverifikasi `canAccessBranch()` serta isolasi `fleet_division_id` di sisi server.

---

## 2. Privasi Data AI, Perangkat IoT/GPS, & Integrasi Pemasok

1. **Minimisasi PII Bantuan AI (`V2-14`)**:
   - `AiAssistantService` hanya menyusun konteks teknis (merek/model/tahun/odometer/keluhan teknis ter-sanitasi) dan menyensor pola telepon (`[PHONE_REDACTED]`) & email (`[EMAIL_REDACTED]`). Nama pelanggan, alamat, NPWP, dan harga tidak disertakan.
   - Provider default adalah `SandboxRuleBasedAiProvider` (nol data keluar ke pihak ketiga). Aktivasi provider LLM eksternal di produksi mensyaratkan DPA privasi & klausa *zero-training on tenant data*.
2. **Privasi Lokasi GPS (`V2-15`)**:
   - Berstatus **`BLOCKED`** — sistem tidak mengumpulkan, menyimpan, ataupun mengirimkan koordinat GPS kendaraan sebelum kebijakan retensi lokasi dan formulir opt-in pemilik kendaraan disetujui.
3. **Keamanan Transaksi Pemasok (`V2-16`)**:
   - Pengiriman PO membutuhkan status `approved`/`ordered`, mencatat request/response audit di `supplier_order_syncs` & `audit_logs`, serta mencegah duplikasi melalui `UNIQUE(tenant_id, idempotency_key)`.
