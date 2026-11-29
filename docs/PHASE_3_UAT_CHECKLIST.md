# Checklist User Acceptance Testing (UAT) Pilot — PHASE 3 (`PHASE_3_UAT_CHECKLIST.md`)

Seluruh 5 skenario wajib di bawah ini telah diuji secara otomatis melalui API & Web pada `PilotReadinessMigrationUatAndReconciliationTest.php`, `Phase2EndToEndAuditTest.php`, dan `OutboxWebhookAndPurchasingTest.php`, serta digunakan sebagai lembar periksa UAT langsung bersama staf bengkel pilot.

---

## Skenario A — Servis Normal End-to-End (14 Langkah)

| No | Langkah Pengujian | Hasil yang Diharapkan | Verifikasi Otomatis | Paraf UAT Bengkel |
| :---: | :--- | :--- | :---: | :---: |
| 1 | Pelanggan melakukan booking | Slot jam cabang terkunci atomik & nomor booking terbit | **`PASS`** | `[ ]` |
| 2 | Booking dikonfirmasi | Status menjadi `confirmed` setelah syarat DP terpenuhi | **`PASS`** | `[ ]` |
| 3 | Kendaraan check-in | Snapshot checklist jenis kendaraan, foto privat, & odometer tersimpan | **`PASS`** | `[ ]` |
| 4 | Work Order dibuat | Konversi 1:1 dari Booking/Check-in tanpa duplikasi | **`PASS`** | `[ ]` |
| 5 | Estimasi disusun (`V1`) | Rincian jasa, suku cadang, diskon, & PPN 11% terhitung akurat | **`PASS`** | `[ ]` |
| 6 | Pelanggan menyetujui estimasi | Status WO mengizinkan pengerjaan & stok cabang otomatis direservasi | **`PASS`** | `[ ]` |
| 7 | Mekanik ditugaskan | Tugas tampil pada akun Web/Flutter mekanik yang bersangkutan | **`PASS`** | `[ ]` |
| 8 | Suku cadang digunakan | `wo_consumption` memotong `qty_on_hand` & `qty_reserved` secara presisi | **`PASS`** | `[ ]` |
| 9 | Mekanik menyelesaikan pekerjaan | Durasi aktual & catatan teknis terekam lengkap | **`PASS`** | `[ ]` |
| 10 | QC dilakukan | Checklist lulus mengubah WO ke `Siap Diambil` + notifikasi WA | **`PASS`** | `[ ]` |
| 11 | Invoice diterbitkan | Item sah ditarik & DP booking otomatis memotong tagihan | **`PASS`** | `[ ]` |
| 12 | Pembayaran dicatat | Pembayaran lunas mengubah `invoice_settled_or_credit_approved = true` | **`PASS`** | `[ ]` |
| 13 | Kendaraan diserahkan | Penerima & `odometer_out` tercatat; WO berstatus `Selesai` | **`PASS`** | `[ ]` |
| 14 | Riwayat servis disinkronkan | `integration_outboxes` otomatis terkirim (`synced`) atau dijadwalkan retry | **`PASS`** | `[ ]` |

---

## Skenario B — Perubahan Estimasi (`V1` → `V2`)
- [x] Mekanik mencatat temuan pekerjaan tambahan beserta lampiran foto.
- [x] Service Advisor mengonversi temuan menjadi revisi Estimasi `V2` tanpa menimpa histori `V1`.
- [x] Status Work Order otomatis kembali terkunci ke `Menunggu Persetujuan`.
- [x] Item tambahan tidak dapat diselesaikan/ditagihkan apabila revisi `V2` ditolak pelanggan.

---

## Skenario C — DP, Webhook Sandbox & Pembayaran Kasir
- [x] DP Tunai langsung sah; bukti Transfer Manual masuk `waiting_verification` dan menahan slot dari pelepasan otomatis.
- [x] Sesi DP Online Sandbox memverifikasi HMAC-SHA256 (`401` bila palsu) & mengabaikan webhook duplikat secara idempoten (`200 OK`, saldo tidak berlipat).
- [x] Pembayaran terlambat setelah booking dibatalkan tidak merebut ulang slot dan dicatat sebagai `overpayment_amount`.
- [x] Refund DP sebelum check-in, alokasi otomatis DP ke Invoice, serta pembayaran Invoice bertahap (Tunai + Transfer) berjalan akurat.

---

## Skenario D — Stok, Pembelian (`PO/GRN`), Transfer Cabang & Opname
- [x] Stok masuk (`opening_balance` & penerimaan `GRN` bertahap/penuh dari `PO`) menambah `qty_on_hand` & memperbarui HPP rata-rata.
- [x] Reservasi saat estimasi disetujui, pengeluaran ke WO, dan retur barang ke gudang tercatat pada `stock_movements`.
- [x] Transfer antar cabang (`Cabang A` → `Cabang B`) menahan stok pada status `in_transit` dan tidak bisa dipakai sebelum dikonfirmasi cabang penerima.
- [x] Selisih Stock Opname wajib disetujui Manajer/Owner; percobaan stok negatif ditolak oleh Service & DB `CHECK`.

---

## Skenario E — Hak Akses & Isolasi Keamanan
- [x] Staf `Cabang A` ditolak mengakses transaksi & laporan `Cabang B` (`403`/`404`).
- [x] Pengguna `Tenant A` ditolak mengakses data maupun berkas privat (`/tenant-files/{uuid}`) milik `Tenant B` (`403`).
- [x] Mekanik ditolak menjalankan fungsi Kasir (`403`).
- [x] Pengemudi/`viewer` armada ditolak menyetujui estimasi armada (`403`), dan PIC divalidasi terhadap batas nominal persetujuan (`422`).
