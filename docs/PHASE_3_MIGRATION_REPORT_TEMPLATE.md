# Template Laporan & Berita Acara Migrasi Data — PHASE 3 (`PHASE_3_MIGRATION_REPORT_TEMPLATE.md`)

## Identitas Eksekusi Migrasi

- **Nama Bengkel (Tenant)**: `________________________________________`
- **Slug Tenant**: `________________________________________`
- **Lingkungan**: `[ ] Staging / Uji` | `[ ] Pilot Produksi`
- **Waktu Eksekusi**: `____-__-__ __:__:__ WIB`
- **Pelaksana Teknis**: `________________________________________`
- **File Backup Pra-Cutover**: `________________________________________` *(Terverifikasi: Ya / Tidak)*

---

## 1. Ringkasan Batch Migrasi (`pilot_migration_batches`)

| Urutan | Tipe Entitas | Nama Berkas Sumber | SHA-256 Checksum (12 char) | Batch UUID | Total Baris | Berhasil Diimpor | Gagal (`Error`) | Perlu Cek Manual | Status |
| :---: | :--- | :--- | :--- | :--- | :---: | :---: | :---: | :---: | :---: |
| 1 | `suppliers` | | | | | | | | |
| 2 | `customers` | | | | | | | | |
| 3 | `vehicles` | | | | | | | | |
| 4 | `spareparts` | | | | | | | | |
| 5 | `opening_balances` | | | | | | | | |

---

## 2. Daftar Baris Gagal (`Error`) & Tindakan Perbaikan

| Tipe Entitas | Baris CSV | Isi / Identitas Data | Alasan Penolakan Sistem | Keputusan / Perbaikan |
| :--- | :---: | :--- | :--- | :--- |
| | | | | |

---

## 3. Daftar Data Ganda / Meragukan (`Manual Review`)

*Data di bawah ini sengaja tidak digabung otomatis oleh sistem untuk mencegah pencampuran kepemilikan kendaraan/pelanggan:*

| Tipe Entitas | Baris CSV | Nomor Telepon / Plat / SKU | Keterangan Temuan | Keputusan Pemilik Bengkel |
| :--- | :---: | :--- | :--- | :--- |
| | | | | |

---

## 4. Verifikasi Pasca-Migrasi & Persetujuan

- [ ] Seluruh saldo awal suku cadang tercatat sebagai `opening_balance` pada kartu stok cabang masing-masing.
- [ ] Perintah `php artisan pilot:reconcile {tenant_slug}` menghasilkan **`PASS` (`0` selisih stok & `0` selisih invoice)**.
- [ ] Pencocokan sampel acak 20 pelanggan, 20 kendaraan, dan 20 item suku cadang sesuai dengan data sumber bengkel.

| Peran | Nama Lengkap | Tanda Tangan | Tanggal |
| :--- | :--- | :--- | :--- |
| **Penanggung Jawab Migrasi** | | | |
| **Kepala Gudang / Operasional** | | | |
| **Pemilik Bengkel (Owner)** | | | |
