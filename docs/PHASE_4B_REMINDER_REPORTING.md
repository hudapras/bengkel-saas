# PHASE 4B — Service Reminder (F-13) & Advanced Reporting + Ekspor Excel/PDF (F-20)

## 1. Pengingat Servis Berkala (F-13)
- **Basis Jadwal Ganda**: Pengingat dihitung dari tanggal servis berikutnya (`scheduled_date`) serta target odometer (`target_odometer`) berdasarkan interval yang dapat dikonfigurasi per `TenantVehicleType`.
- **Anti-Rekayasa Odometer**: Jika odometer aktual pada kendaraan maupun Work Order bernilai `0` atau belum tersedia, sistem menyimpan `base_odometer = null` dan `target_odometer = null` (tidak pernah mengarang perkiraan odometer).
- **Siklus Status & Pencegahan Pengiriman Ganda**: Mendukung status `scheduled`, `due`, `sent`, `completed`, `cancelled`, dan `failed` dengan kunci `idempotency_key` serta pemeriksaan `sent_at`/`notification_id` di dalam transaksi `SELECT ... FOR UPDATE`. Saat WO baru selesai untuk kendaraan yang sama, pengingat lama otomatis menjadi `completed` dan berhenti dikirim.
- **Kepatuhan Persetujuan Komunikasi Pelanggan**: Memeriksa `customers.communication_opt_in` & `communication_opted_out_at` sebelum pengiriman oleh command terjadwal `php artisan reminders:process-due`.

## 2. Laporan Lanjutan & Ekspor Excel/PDF (F-20)
- **Metode Costing Suku Cadang**: *Moving Weighted Average (Rata-Rata Tertimbang Bergerak)* yang dibekukan pada `unit_cost_snapshot` saat pengeluaran stok/penerbitan invoice. Pembelian baru dengan harga berbeda **tidak pernah menimpa HPP transaksi historis**.
- **Laporan Laba Kotor Suku Cadang (`5.1`)**: Menghitung `Penjualan Bersih Suku Cadang (Invoice Sah Non-Void) - HPP Historis Suku Cadang Terjual`, memperhitungkan retur WO (`wo_return`), memisahkan pemakaian WO yang belum difinalisasi ke invoice, serta berlabel tegas **Bukan Laporan Laba Bersih**.
- **Laporan Nilai Stok (`5.2`)**: Menampilkan seluruh SKU aktif per cabang **termasuk item tanpa saldo (`qty_on_hand = 0`)**, status stok minimum, nilai aset HPP, dan tanggal pembaruan.
- **Produktivitas Mekanik (`5.3`)**: Menyajikan jumlah WO ditangani, pekerjaan selesai, waktu mulai/selesai, durasi pengerjaan tercatat (tanpa menyamakan durasi WO dengan jam kerja efektif), dan jumlah pengembalian dari QC (`qc_rework_count`).
- **Ekspor Native Excel (`.xlsx`) & PDF (`.pdf`) (`5.4`)**: Menghasilkan berkas OpenXML `.xlsx` dan dokumen `%PDF-1.4` biner beridentitas bengkel, cabang, tanggal cetak, ringkasan, dan rincian dalam format Rupiah sesuai isolasi tenant & cabang.
