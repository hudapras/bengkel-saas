# Prosedur & Hasil Rekonsiliasi Stok Gudang — PHASE 3 (`PHASE_3_STOCK_RECONCILIATION.md`)

Rekonsiliasi stok merupakan gerbang wajib kelulusan pilot untuk memastikan tidak ada selisih tak terjelaskan antara kartu mutasi stok (`stock_movements`), saldo sistem cabang (`branch_inventories`), dan perhitungan fisik gudang (`stock_opnames`).

---

## 1. Rumus Keseimbangan Buku Besar Stok (`PilotReconciliationService`)

Untuk setiap kombinasi `(branch_id, sparepart_id)`:

$$\text{Expected On-Hand} = \text{Opening Balance} + \text{Purchase GRN} + \text{Stock In} + \text{Transfer In} + \text{WO Return} \pm \text{Opname Adjustment} - \text{WO Consumption} - \text{Transfer Out} - \text{Manual Stock Out}$$

$$\text{Variance Ledger} = \text{System } \texttt{qty\_on\_hand} - \text{Expected On-Hand} = 0$$

$$\text{Variance Reserved} = \text{System } \texttt{qty\_reserved} - \sum \texttt{reserved\_change} = 0$$

Setiap baris mutasi menyimpan `performed_by` (pengguna pelaksana), `occurred_at`, serta `reference_type` / `reference_id` (dokumen WO, PO/GRN, Transfer, atau Opname) pada tabel *immutable* `stock_movements`.

---

## 2. Perintah Eksekusi Rekonsiliasi Harian & Akhir Pilot

```powershell
# Rekonsiliasi seluruh cabang dalam tenant pilot:
php artisan pilot:reconcile {tenant_slug} --type=stock

# Rekonsiliasi khusus satu cabang (mis. Cabang Jakarta Selatan):
php artisan pilot:reconcile {tenant_slug} --branch=JKT-SLT --type=stock
```

---

## 3. Hasil Verifikasi Rekonsiliasi Simulasi Pilot Dua Cabang

Berdasarkan eksekusi `PilotReadinessMigrationUatAndReconciliationTest`:
- **Cabang Diuji**: `Cabang Jakarta Selatan (JKT-SLT)` & `Cabang Bandung Utara (BDG-UTR)`
- **Transaksi Diuji**: Migrasi `opening_balance` (`+20` di JKT, `+10` di BDG), Transfer antar cabang `4 pcs` (`JKT 16`, `BDG 14`), Reservasi & Pemakaian WO `4 pcs` di JKT (`JKT akhir = 12 pcs`, `qty_reserved = 0`).
- **Hasil Pencocokan Sistem vs Mutasi**: **`MATCH` (`discrepancy_count = 0`, Status: `PASS`)**.
