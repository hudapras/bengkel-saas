# PHASE 4A — Quality Control (F-08) & Purchasing + Minimum Stock Alert (F-10)

## 1. Ringkasan Implementasi

Subphase 4A memperluas fondasi Quality Control dan Pembelian Suku Cadang menjadi siklus operasional penuh yang terdokumentasi, memiliki snapshot historis yang tidak dapat rusak oleh perubahan template, serta terintegrasi ke Web dan Aplikasi Mobile Flutter.

### Fitur F-08 — Quality Control Lanjutan
- **Template Checklist QC per Jenis Kendaraan**: Dikonfigurasi pada `tenant_vehicle_types` (`qc_required` & `qc_checklist_config`).
- **Snapshot Historis & Nomor Siklus (`attempt_number`)**: Setiap pemeriksaan QC menyimpan `checklist_template_snapshot` dan nomor siklus (`#1, #2, ...`) sehingga perubahan template di masa depan **tidak pernah mengubah hasil QC historis** dan pengulangan QC tidak menimpa pemeriksaan sebelumnya.
- **Perlindungan Estimasi & Gate Siap Diambil**: Pemeriksaan QC tidak memodifikasi dokumen estimasi yang telah disetujui, serta menahan transisi `ready_for_pickup` apabila `qc_required = true` dan QC belum lulus.
- **Foto Pemeriksaan & Tugas Rework Mekanik Otomatis**: Mendukung unggah foto bukti pada header maupun item QC di penyimpanan privat tenant; bila hasil `failed_rework`, sistem mengembalikan WO ke `in_progress`, membuka kembali penugasan mekanik (`rework_count++`, `rework_notes`), mengirim notifikasi `qc_rework_assigned`, dan menampilkannya pada kartu tugas mekanik di Web & **Flutter Mobile**.

### Fitur F-10 — Purchasing & Minimum Stock Alert
- **Master Pemasok Lengkap**: Tambah, ubah, aktif/nonaktif pemasok (pemasok nonaktif ditolak saat pembuatan PO baru), dan riwayat transaksi pembelian per pemasok (`GET /api/v1/suppliers/{supplier}`).
- **Siklus Status Purchase Order**: Mendukung `draft` → `submitted` → `approved` → `ordered` → `partially_received` → `received` serta `cancelled` dengan alasan wajib. Pembuatan/persetujuan PO saja **tidak pernah menambah stok**.
- **Penerimaan Barang (GRN) Anti-Duplikat & Pemisahan Barang Rusak/Kurang**: Dilindungi `idempotency_key` unik per tenant, mendukung lampiran dokumen/foto privat, serta memisahkan `qty_received` (barang baik penambah stok & HPP rata-rata) dari `qty_damaged` dan `qty_short`.
- **Koreksi Historis Resmi (`purchase_return`)**: Pengembalian barang ke pemasok dicatat melalui mutasi kartu stok `purchase_return` tanpa menghapus/mengubah diam-diam transaksi GRN historis.
- **Minimum Stock Alert (`3.4`)**: Pengaturan `min_stock` per item & cabang (`PUT /api/v1/inventory/min-stock`), daftar stok kritis/menipis berfilter cabang, notifikasi internal ke petugas gudang/manajer, dan tautan praisi pembuatan PO tanpa auto-PO.
