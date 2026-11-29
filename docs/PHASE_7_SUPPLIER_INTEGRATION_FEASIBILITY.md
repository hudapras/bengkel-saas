# PHASE 7F — SUPPLIER ORDER INTEGRATION FEASIBILITY REPORT (V2-16)
## Bengkel Management System (BMS SaaS)

**Status Fitur**: **`BLOCKED (PRODUCTION — BELUM ADA PEMASOK LIVE)`** | **`FEASIBLE FOR ADAPTER & CONTRACT (SANDBOX / FEATURE-FLAGGED)`**

---

## 1. Evaluasi Prasyarat Integrasi Pemasok

| Prasyarat Wajib Tahap F | Kondisi Aktual | Status |
|---|---|---|
| **Minimal 1 Pemasok Bersedia Terhubung** | Belum ada distributor/pemasok suku cadang resmi yang menandatangani kesiapan integrasi API/EDI. | **BLOCKED (EXTERNAL)** |
| **Kesepakatan API, Mapping SKU, Harga, & Satuan** | Belum ada spesifikasi API live dari pemasok; pemetaan `sparepart_id` ↔ `supplier_sku` & konversi satuan perlu disiapkan di sisi BMS. | **NEEDS ADAPTER & MAPPING** |
| **Kontrol Bisnis & Stok** | Modul Purchasing Phase 4A sudah memiliki persetujuan PO (`approved`), penerimaan barang sah (`GoodsReceipt`), dan `idempotency_key`. | **PASS** |

---

## 2. Keputusan & Rekomendasi Sesuai Aturan Tahap F

Sesuai instruksi Tahap F (*"Jika pemasok belum siap, buat adapter dan dokumentasi kontrak integrasi tanpa mengklaim integrasi produksi sudah tersedia"*):
1. **TIDAK mengklaim** integrasi pemasok produksi sudah tersedia.
2. Apabila disetujui untuk tahap implementasi berikutnya, yang dibangun adalah **fondasi adapter & rekonsiliasi** di balik feature flag `v2_supplier_integration` (default `false`):
   - `SupplierOrderProviderInterface` + `SandboxSupplierOrderProvider` (timeout, retry, idempotency, request/response logging).
   - Tabel `supplier_sku_mappings` (`supplier_id`, `sparepart_id`, `supplier_sku`, `supplier_unit`, `conversion_factor`).
   - Tabel `supplier_order_syncs` (`purchase_order_id`, `external_order_id`, `idempotency_key`, `sync_status`, `supplier_status`, `reconciliation_status`).
   - **Aturan Wajib**: Pengiriman PO ke pemasok hanya bisa dilakukan setelah PO berstatus `approved` oleh pejabat berwenang, kegagalan integrasi tidak menghapus PO lokal, dan pengiriman PO **tidak pernah** otomatis menambah stok gudang (stok hanya bertambah melalui GRN sah).
