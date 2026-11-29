# Prosedur & Hasil Rekonsiliasi Invoice, DP & Piutang — PHASE 3 (`PHASE_3_INVOICE_RECONCILIATION.md`)

Rekonsiliasi finansial memverifikasi konsistensi penuh antara dokumen Invoice aktif (non-void), alokasi Uang Muka (DP Booking), penerimaan kas/bank kasir, refund, dan saldo piutang berjalan **tanpa pernah memodifikasi transaksi historis secara diam-diam**.

---

## 1. Empat Persamaan Akuntansi Wajib per Invoice (`PilotReconciliationService`)

1. **Keseimbangan Nilai Tagihan**:
   $$\text{Subtotal Jasa} + \text{Subtotal Suku Cadang} + \text{Biaya Tambahan} - \text{Diskon} + \text{PPN} = \texttt{grand\_total}$$
2. **Keseimbangan Alokasi DP**:
   $$\sum \texttt{payment\_allocations (active)} = \texttt{invoices.dp\_allocated\_amount}$$
3. **Keseimbangan Pembayaran Kasir Bersih**:
   $$\sum (\text{Pembayaran Masuk Terapan} - \text{Refund Terapan}) = \texttt{invoices.paid\_amount}$$
4. **Keseimbangan Saldo Piutang**:
   $$\max(0, \texttt{grand\_total} - \texttt{dp\_allocated\_amount} - \texttt{paid\_amount}) = \texttt{invoices.balance\_due}$$

---

## 2. Perintah Eksekusi Rekonsiliasi Invoice

```powershell
php artisan pilot:reconcile {tenant_slug} --type=invoices
```

---

## 3. Hasil Verifikasi Rekonsiliasi Simulasi Pilot

Berdasarkan eksekusi otomatis pada `PilotReadinessMigrationUatAndReconciliationTest`:
- **Nilai Jasa**: `Rp 200.000`
- **Nilai Suku Cadang (4 pcs Busi Iridium)**: `Rp 500.000`
- **PPN 11%**: `Rp 77.000` → **Grand Total Invoice**: `Rp 777.000`
- **DP Booking Dialokasikan**: `Rp 100.000`
- **Pembayaran Bertahap 1 (Tunai)**: `Rp 300.000`
- **Pembayaran Bertahap 2 (Transfer)**: `Rp 377.000`
- **Sisa Piutang (`balance_due`)**: `Rp 0`
- **Invoice Tidak Seimbang (`unbalanced_count`)**: **`0` (Status: `PASS`)**.
