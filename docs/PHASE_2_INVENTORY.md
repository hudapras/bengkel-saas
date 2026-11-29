# Dokumentasi Modul Inventori & Suku Cadang — PHASE 2C (`docs/PHASE_2_INVENTORY.md`)

Modul **PHASE 2C** telah terimplementasi penuh dengan arsitektur akuntansi stok cabang bebas *race condition* dan *immutable stock ledger*.

---

## 1. Prinsip Akuntansi Saldo Stok per Cabang (`branch_inventories`)

Setiap suku cadang pada setiap cabang memiliki 3 indikator saldo yang dijaga oleh penguncian baris `SELECT ... FOR UPDATE` (diurutkan berdasarkan `sparepart_id ASC` untuk mencegah *deadlock*) serta konstrain database MySQL `CHECK`:
- `qty_on_hand` (`>= 0`): Jumlah fisik nyata yang ada di rak gudang cabang.
- `qty_reserved` (`>= 0` dan `<= qty_on_hand`): Jumlah yang sedang dikunci untuk Work Order yang estimasinya telah disetujui namun belum dikeluarkan fisik.
- `qty_available = qty_on_hand - qty_reserved` (`>= 0`): Saldo bebas yang boleh dijual, dikeluarkan, atau ditransfer ke cabang lain.

---

## 2. Sepuluh Tipe Mutasi Kartu Stok (`stock_movements` — Immutable Append-Only)

| Kode `movement_type` | Perubahan `qty_on_hand` | Perubahan `qty_reserved` | Pemicu Operasional |
| :--- | :---: | :---: | :--- |
| `opening_balance` | `+N` | `0` | Pengisian saldo stok awal cabang |
| `stock_in` | `+N` | `0` | Penerimaan stok masuk gudang & pembaruan HPP rata-rata tertimbang |
| `stock_out` | `-N` | `0` | Pengeluaran manual gudang (divalidasi `<= qty_available`) |
| `reservation` | `0` | `+N` | Otomatis saat Estimasi WO disetujui pelanggan/PIC atau reservasi manual |
| `reservation_release` | `0` | `-N` | Otomatis saat Work Order dibatalkan (`WorkOrderStateMachine`) |
| `wo_consumption` | `-N` | `-min(N, locked)` | Pengeluaran/pemakaian aktual suku cadang ke Work Order |
| `wo_return` | `+N` | `0` | Pengembalian barang tidak terpakai dari WO ke gudang cabang |
| `stock_adjustment` | `+/-N` | `0` | Penyesuaian selisih fisik Stock Opname setelah disetujui Manager/Owner |
| `stock_transfer_out` | `-N` (Cabang Asal) | `0` | Pengiriman transfer antar cabang (`status = in_transit`) |
| `stock_transfer_in` | `+N` (Cabang Tujuan) | `0` | Konfirmasi penerimaan fisik oleh cabang tujuan (`status = received`) |
