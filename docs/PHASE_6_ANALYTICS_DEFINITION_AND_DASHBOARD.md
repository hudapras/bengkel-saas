# PHASE 6E — BUSINESS INTELLIGENCE & ANALYTICS DEFINITION
## Bengkel Management System (BMS SaaS)

Endpoint API: **`GET /api/v1/reports/executive-bi`** ([ReportingService::buildExecutiveBiDashboard](file:///c:/laragon/www/bengkl-new/app/Services/Reporting/ReportingService.php)) — tunduk penuh pada isolasi tenant & hak akses cabang (`resolveAllowedBranchIds`).

---

## Kamus Definisi 11 KPI Resmi (Terverifikasi Sumber Transaksi)

| No | Nama KPI | Kunci JSON | Rumus & Sumber Data | Catatan Kejujuran Akuntansi |
|---|---|---|---|---|
| 1 | **Jumlah Work Order per Periode** | `kpis.work_orders_count` | `COUNT(work_orders)` pada rentang `created_at` & cabang diizinkan | Termasuk seluruh status dalam periode |
| 2 | **Nilai Transaksi per Cabang** | `branch_performance[].total_transaction_value` | `SUM(invoices.grand_total)` untuk `status != 'voided'` per `branch_id` | Non-Owner hanya melihat cabang yang ditugaskan |
| 3 | **Nilai Jasa vs Suku Cadang** | `kpis.service_revenue`, `kpis.sparepart_revenue` | `SUM(subtotal_services)` vs `SUM(subtotal_parts + additional_fees)` pada invoice sah | Selaras dengan Invoice resmi |
| 4 | **Gross Profit Suku Cadang** | `kpis.sparepart_gross_profit` | Penjualan bersih suku cadang (dikurangi retur WO) − HPP historis (`unit_cost_snapshot`) | **WAJIB berlabel `BUKAN Laba Bersih`** karena biaya operasional (gaji, sewa, listrik) tidak dicatat di sini |
| 5 | **Nilai Persediaan Stok** | `kpis.inventory_valuation_total` | `SUM(qty_on_hand * average_cost)` pada `branch_inventories` | Mencakup seluruh item termasuk yang bersaldo `0` |
| 6 | **Produktivitas Mekanik** | `mechanic_productivity_summary` | WO ditangani, pekerjaan selesai, durasi tercatat, & jumlah pengembalian QC (`rework`) | Berdasarkan log aktual, bukan perkiraan |
| 7 | **Kendaraan Kembali Servis** | `kpis.repeat_service_vehicles_count`, `repeat_service_vehicle_rate_pct` | Persentase kendaraan dengan `>= 2` WO tidak dibatalkan terhadap total kendaraan unik | Mengukur retensi pelanggan bengkel |
| 8 | **Tingkat Pembatalan Booking** | `kpis.booking_cancellation_rate_pct` | `(COUNT(status IN cancelled,expired) / COUNT(bookings)) * 100` | Mengukur efektivitas kebijakan DP & reminder |
| 9 | **Waktu Penyelesaian WO** | `kpis.avg_work_order_completion_hours` | Rata-rata selisih `entered_at` → `completed_at` (jam) pada WO berstatus `completed` | Hanya menghitung WO dengan timestamp lengkap |
| 10 | **Piutang Armada** | `kpis.fleet_receivables_total` | `SUM(invoices.balance_due)` di mana `fleet_company_id IS NOT NULL` & `status != 'voided'` | Konsisten dengan Monthly Billing Statement |
| 11 | **Performa Cabang** | `branch_performance` | Peringkat cabang berdasarkan total transaksi, jumlah WO, jasa/part, & piutang berjalan | Dibatasi ketat pada `allowedBranchIds` & `tenant_id` |
