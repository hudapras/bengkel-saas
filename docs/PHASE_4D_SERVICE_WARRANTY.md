# PHASE 4D — SERVICE WARRANTY (F-15)
## Bengkel Management System (BMS SaaS)

**Status Subfase**: `COMPLETED` (Terverifikasi Otomatis)

---

## 1. Kebijakan & Sertifikat Garansi Servis

1. **Konfigurasi Kebijakan (`tenant_warranty_settings`)**:
   - Menyimpan `default_duration_days`, `default_km_limit`, `coverage_terms`, `exclusions_notes`, dan `auto_issue_on_wo_complete`.
   - **Tanpa Klausa Hukum Rekaan**: Default `coverage_terms` dan `exclusions_notes` bernilai `NULL` hingga diisi resmi oleh Pemilik Bengkel / Manager.
2. **Sertifikat Garansi (`service_warranties`)**:
   - Terkait ke `work_order_id` asal dan `vehicle_id`, menyimpan `warranty_number`, `start_date`, `end_date`, `start_odometer`, `max_odometer`, serta `covered_items_snapshot` (snapshot item jasa/sparepart yang tercakup).

---

## 2. Alur Klaim Garansi & Work Order Rework

1. **Pengajuan & Validasi Masa Aktif (`ServiceWarrantyService::submitClaim`)**:
   - Menolak pengajuan klaim apabila tanggal klaim melewati `end_date` (otomatis memperbarui status garansi menjadi `expired`) atau `claimed_odometer` melampaui `max_odometer`.
2. **Pemeriksaan & Keputusan (`inspectClaim` & `decideClaim`)**:
   - Staf bengkel mencatat `inspection_notes`.
   - Owner / Manager memutuskan `approved` atau `rejected`. Penolakan klaim **wajib** mencantumkan `rejection_reason`.
3. **Work Order Perbaikan Ulang (`createReworkWorkOrder`)**:
   - Membuat Work Order baru bertanda `is_warranty_rework = true` dengan referensi `origin_work_order_id` dan `warranty_claim_id`.
   - **Rp 0 Beban Pelanggan & Nol Pendapatan Ganda**: Item garansi pada Rework WO memiliki `unit_price = 0` dan `subtotal = 0` untuk pelanggan, serta dicegah menerbitkan invoice penjualan Rp 0 agar tidak menggandakan pendapatan.
   - **Proteksi Biaya Tambahan Baru**: Jika staf menambahkan item berbayar baru (`subtotal > 0`) di luar cakupan garansi pada Rework WO, sistem otomatis me-reset `has_approved_estimate = false` sehingga tidak dapat dikerjakan/ditagihkan tanpa persetujuan estimasi baru pelanggan.
   - **Akuntansi Beban Internal Terpisah**: Beban jasa internal & HPP suku cadang yang dipakai pada rework garansi tercatat terpisah pada `internal_rework_cost` (`warranty_claims` & `work_orders`) dan dilaporkan melalui `/api/v1/warranties/summary`.
