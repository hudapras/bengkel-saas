# PHASE 8E — ADVANCED OPERATIONAL INTELLIGENCE PROPOSAL
## Bengkel Management System (BMS SaaS)

**Disclaimer Wajib**: Seluruh laporan operasional & BI pada BMS SaaS adalah **laporan analitik manajemen operasional**, **BUKAN** laporan akuntansi keuangan resmi (Neraca / Laba Rugi komprehensif PSAK) sebelum modul pembukuan biaya operasional (gaji, sewa, penyusutan, kas kecil) dan kontrol akuntansi formal diimplementasikan.

---

## Proposal Ekspansi Analitik Lintas Proses

| Kandidat Analitik | Status Saat Ini | Sumber Data & Kontrol Akurasi | Catatan Keterbatasan |
|---|---|---|---|
| **Tren Pendapatan, Performa Cabang, Repeat Vehicle, & Pemakaian Stok** | **SUDAH TERSEDIA** di `GET /api/v1/reports/executive-bi` & `/reports` | `invoices` (`status != 'voided'`), `work_orders`, `stock_movements` — terisolasi per `tenant_id` & `allowedBranchIds`. | Membedakan tanggal terbit invoice (`issued_at`) vs tanggal pembayaran (`paid_at`) untuk menghindari salah tafsir arus kas vs omzet. |
| **Margin per Kategori Layanan & Sparepart** | **PARSIAL** (Sparepart Gross Profit tersedia; margin jasa murni butuh biaya tenaga kerja langsung) | `invoice_items` + `unit_cost_snapshot` − retur WO. | Tetap berlabel **`BUKAN Laba Bersih`**. |
| **Pencatatan Biaya Operasional Bengkel** | **BELUM TERSEDIA** (Usulan P2) | Membutuhkan modul baru `branch_operational_expenses` (sewa, listrik, gaji, ATK) ber-RBAC Owner/Finance. | Hanya dibangun jika bengkel menginginkan estimasi laba operasional di BMS alih-alih di software akuntansi terpisah. |
| **Pemanfaatan Mekanik & Bay Servis** | **PARSIAL** (`MechanicProductivityReport` tersedia; pemetaan bay fisik belum ada) | `mechanic_work_logs`, `mechanic_assignments`, & usulan master `branch_service_bays`. | Tandai `data_incomplete` bila mekanik tidak menekan mulai/selesai log kerja. |
| **Efektivitas Promosi / Voucher** | **BELUM TERSEDIA** (Usulan P3) | Menunggu modul voucher/poin (bukan bagian PRD V1). | Jangan dibangun sebelum ada kebutuhan kampanye nyata dari bengkel. |
