# PHASE 7C — FLEET ANALYTICS DATA QUALITY & FEASIBILITY REPORT (V2-13)
## Bengkel Management System (BMS SaaS)

**Status Fitur**: **`FEASIBILITY PASSED (SIAP IMPLEMENTASI BER-FEATURE FLAG)`**

---

## 1. Pemeriksaan Kualitas & Stabilitas Data Armada

| Aspek Pemeriksaan | Hasil Audit Skema & Data | Status |
|---|---|---|
| **Identitas Kendaraan Stabil** | Seluruh relasi (`work_orders`, `invoices`, `service_reminders`, `fleet_vehicle_placement_histories`) mengikat `vehicles.id` (BIGINT PK) dan `vehicles.uuid`, **bukan** `plate_number` sebagai primary key — aman bila plat nomor berubah. | **PASS** |
| **Kelengkapan Data Servis & Biaya** | `work_orders`, `invoices` (`subtotal_services`, `subtotal_parts`, `grand_total`, `balance_due`), dan `service_reminders` (`next_service_date`, `target_odometer`, `status`) sudah terstruktur per `vehicle_id`, `fleet_company_id`, `fleet_division_id`, dan `branch_id`. | **PASS** |
| **Kelengkapan Data Waktu Henti (Downtime)** | `work_orders` memiliki `entered_at` dan `completed_at`. Untuk WO yang belum selesai atau kehilangan salah satu timestamp (atau `completed_at < entered_at`), downtime **TIDAK BOLEH dihitung/dikarang** dan wajib ditandai `data_incomplete = true` beserta daftar alasan ketidaklengkapan. | **PASS (WITH STRICT GUARD)** |

---

## 2. Definisi Metrik & Sumber Data yang Akan Ditampilkan

1. **Jadwal Perawatan Kendaraan**: Diambil dari `service_reminders` aktif (`scheduled`/`due`) berdasarkan `vehicle_id`.
2. **Biaya Servis per Kendaraan & Kelompok Armada/Divisi**: Agregasi `invoices` sah (`status != 'voided'`).
3. **Frekuensi Servis**: Jumlah `work_orders` non-`cancelled` dalam periode filter + rata-rata jarak antar-servis bila >= 2 kunjungan.
4. **Waktu Henti (Downtime)**: Hanya dihitung dari WO `completed` yang memiliki `entered_at` dan `completed_at` valid (`completed_at >= entered_at`), dinyatakan dalam jam (`total_downtime_hours`, `avg_downtime_hours`), disertai indikator `incomplete_downtime_wo_count`.
5. **Kontrol Akses**: Diaktifkan melalui feature flag `v2_fleet_analytics` per tenant, tunduk pada `FleetCompanyPolicy`, isolasi `fleet_division_id`, dan hak akses cabang staf.
