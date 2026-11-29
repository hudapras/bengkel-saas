# Spesifikasi Pemetaan & Pembersihan Data Migrasi — PHASE 3 (`PHASE_3_DATA_MAPPING.md`)

Dokumen ini mendefinisikan format berkas CSV standar yang harus diserahkan oleh pihak bengkel sebelum proses migrasi dijalankan menggunakan `php artisan pilot:migrate`. Sistem **tidak mengarang asumsi struktur database lama** dan **tidak menggabungkan data yang meragukan secara otomatis**.

---

## 1. Kesiapan Objek Migrasi

| Objek Data | Dapat Dimigrasikan Otomatis? | Metode Migrasi | Catatan Penting |
| :--- | :---: | :--- | :--- |
| **1. Cabang (`branches`)** | Ya (Pra-syarat) | UI Pengaturan Cabang / Seeder | Dibuat terlebih dahulu (minimal Cabang A & Cabang B) agar `branch_code` menjadi acuan sah. |
| **2. Pengguna (`users`)** | Ya | UI Undang Pengguna (`/users`) | Menggunakan fitur undangan resmi agar setiap staf mengatur kata sandi sendiri secara aman. |
| **3. Pelanggan (`customers`)** | Ya | `pilot:migrate customers` | Deteksi telepon duplikat diarahkan ke daftar pemeriksaan manual. |
| **4. Kendaraan (`vehicles`)** | Ya | `pilot:migrate vehicles` | Memvalidasi format plat nomor, keunikan VIN, dan kecocokan `customer_code`. |
| **5. Suku Cadang (`spareparts`)** | Ya | `pilot:migrate spareparts` | Memvalidasi keunikan `sku`, satuan, harga pokok >= 0, dan harga jual >= 0. |
| **6. Pemasok (`suppliers`)** | Ya | `pilot:migrate suppliers` | Master vendor pembelian untuk modul PO & GRN. |
| **7. Saldo Stok Awal (`opening_balances`)** | Ya | `pilot:migrate opening_balances` | Dicatat khusus sebagai `movement_type = opening_balance` per cabang (bukan penjualan/pembelian). |
| **8. Riwayat Servis Lama** | Dokumentasi Arsip / Bertahap | Lampiran/Catatan Historis | Transaksi akuntansi/invoice sistem lama **tidak** disuntikkan paksa ke jurnal aktif agar tidak merusak rekonsiliasi kas periode pilot; piutang berjalan lama dicatat terpisah pada buku cutover. |

---

## 2. Format Header CSV Standar

### 2.1 Pelanggan (`customers.csv`)
```csv
customer_code,customer_type,name,phone,email,address,city,branch_code
CUST-1001,individual,Budi Santoso,081288881111,budi@example.com,Jl. Fatmawati No. 10,Jakarta Selatan,JKT-SLT
```

### 2.2 Kendaraan (`vehicles.csv`)
```csv
plate_number,vin,brand,model,production_year,current_odometer,vehicle_type,customer_code
B 2468 PQR,MHKM5EA3JPK112233,Toyota,Avanza,2023,18500,mobil,CUST-1001
```

### 2.3 Master Suku Cadang (`spareparts.csv`)
```csv
sku,barcode,name,brand,unit,cost_price,selling_price,min_stock
FLT-OIL-AVZ,8990011223344,Filter Oli Avanza/Xenia,Daihatsu Genuine,pcs,35000,55000,10
```

### 2.4 Pemasok (`suppliers.csv`)
```csv
code,name,contact_person,phone,payment_term_days
SUP-001,PT Mitra Suku Cadang Utama,Hendra,0215551234,30
```

### 2.5 Saldo Stok Awal Cabang (`opening_balances.csv`)
```csv
branch_code,sku,physical_qty,unit,unit_cost,opname_date,officer_name,notes
JKT-SLT,FLT-OIL-AVZ,25,pcs,35000,2026-11-29,Rudi Gudang,Hasil perhitungan fisik opname awal pilot
```

---

## 3. Aturan Data Cleaning & Penolakan Otomatis (`PilotMigrationService`)

1. **Pelanggan Ganda**: Nomor telepon yang sudah ada di dalam CSV yang sama maupun di database tenant dimasukkan ke `manual_reviews` (tidak ditimpa/digabung diam-diam).
2. **Plat Nomor Kosong / Tidak Valid**: Ditolak pada `errors` per nomor baris apabila kosong atau tidak memenuhi pola plat kendaraan Indonesia (`^[A-Z]{1,2}\s?\d{1,4}\s?[A-Z]{1,3}$`).
3. **VIN Duplikat**: Ditolak pada `errors` per baris untuk menjaga integritas identitas rangka kendaraan.
4. **Nomor Telepon Tidak Valid**: Ditolak apabila panjang digit numerik `< 8` digit.
5. **Relasi Tidak Ditemukan**: Kendaraan dengan `customer_code` tidak terdaftar, jenis kendaraan tidak dikenal, atau saldo stok dengan `branch_code`/`sku` tidak ditemukan langsung ditolak beserta nomor barisnya.
6. **Kuantitas Stok Negatif / Tanpa Cabang**: Baris `opening_balances` dengan `physical_qty <= 0` atau `branch_code` kosong ditolak keras.
