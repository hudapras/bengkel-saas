# Spesifikasi REST API v1 — PHASE 2

Dokumen ini mendokumentasikan seluruh endpoint REST API `/api/v1` yang ditambahkan pada **PHASE 2**, dimulai dari implementasi aktif **PHASE 2A**.

---

## 1. Endpoint Aktif PHASE 2A

Seluruh endpoint wajib menyertakan `Authorization: Bearer <sanctum_token>`, `Accept: application/json`, dan opsional `X-Branch-ID` serta `Idempotency-Key`.

### 1.1 Booking & Kapasitas Slot
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/booking-slots?branch_id=&date=` | Tenant User | Mengecek ketersediaan kuota per jam pada cabang dan tanggal tertentu. |
| `GET` | `/api/v1/bookings` | `BookingPolicy::viewAny` | Daftar booking (mendukung filter `status`, `date`, pencarian `q`). |
| `POST` | `/api/v1/bookings` | `BookingPolicy::create` | Membuat booking terjadwal atau walk-in (mendukung registrasi cepat pelanggan & kendaraan baru). |
| `GET` | `/api/v1/bookings/{booking}` | `BookingPolicy::view` | Detail lengkap booking beserta snapshot layanan, riwayat pembayaran DP, & tautan WO. |
| `POST` | `/api/v1/bookings/{booking}/confirm` | `BookingPolicy::update` | Mengonfirmasi booking (ditolak jika DP wajib belum terbayar sah). |
| `PATCH` | `/api/v1/bookings/{booking}/reschedule` | `BookingPolicy::update` | Mengubah jadwal tanggal/jam dengan pemindahan kunci slot atomik. |
| `POST` | `/api/v1/bookings/{booking}/cancel` | `BookingPolicy::cancel` | Membatalkan booking disertai alasan wajib & melepaskan slot. |

### 1.2 Pengaturan & Pembayaran Uang Muka (DP Booking)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/dp-settings` | Tenant User | Membaca kebijakan DP, nominal/persentase, batas waktu, & rekening tujuan bengkel. |
| `PUT` | `/api/v1/dp-settings` | `dp_settings.manage` | Memperbarui kebijakan DP bengkel. |
| `GET` | `/api/v1/booking-payments` | `BookingPaymentPolicy::viewAny` | Daftar transaksi pembayaran DP booking. |
| `POST` | `/api/v1/bookings/{booking}/payments` | Staf / Pelanggan | Mencatat DP Tunai (`cash` -> `success`) atau mengunggah bukti transfer manual (`manual_transfer` -> `waiting_verification`), dilindungi `Idempotency-Key`. |
| `POST` | `/api/v1/booking-payments/{payment}/verify` | `booking_payments.verify` | Kasir/Owner menyetujui (`approve`) atau menolak (`reject`) bukti transfer manual. |
| `POST` | `/api/v1/booking-payments/{payment}/refund` | `booking_payments.verify` | Mencatat pengembalian dana DP penuh atau sebagian (`refunded` / `partially_refunded`). |

### 1.3 Vehicle Check-in & Inspeksi
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/checkins` | `checkins.view` | Daftar riwayat penerimaan kendaraan cabang. |
| `POST` | `/api/v1/checkins` | `checkins.create` | Menyimpan check-in, snapshot checklist inspeksi, foto privat multi-sudut (`multipart/form-data`), pencatatan/verifikasi odometer, dan menerbitkan Work Order 1:1. |
| `GET` | `/api/v1/checkins/{checkin}` | `VehicleCheckinPolicy::view` | Detail dokumen check-in, hasil checklist snapshot, daftar foto, & status odometer. |

### 1.4 Work Order Core
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/work-orders` | `WorkOrderPolicy::viewAny` | Daftar Work Order cabang / pelanggan / armada (filter 9 status & pencarian). |
| `POST` | `/api/v1/work-orders` | `work_orders.create` | Membuat Work Order baru. |
| `GET` | `/api/v1/work-orders/{workOrder}` | `WorkOrderPolicy::view` | Detail lengkap Work Order beserta item snapshot & histori perubahan status. |
| `POST` | `/api/v1/work-orders/{workOrder}/transition` | `work_orders.transition` | Mengubah status WO secara terkendali melalui `WorkOrderStateMachine`. |
| `POST` | `/api/v1/work-orders/{workOrder}/items` | `work_orders.update` | Menambahkan item jasa/suku cadang dengan penyimpanan harga snapshot. |
| `POST` | `/api/v1/work-order-items` | `work_orders.update` | Alias penambahan item pekerjaan WO. |

### 1.5 Estimasi Ber-versi & Persetujuan Multi-Kanal (PHASE 2B)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/estimates` | `EstimatePolicy::viewAny` | Daftar estimasi sesuai cakupan cabang / pelanggan / armada. |
| `GET` | `/api/v1/estimates/{estimate}` | `EstimatePolicy::view` | Detail estimasi beserta seluruh histori versi (`V1, V2...`) dan jejak persetujuan. |
| `GET` | `/api/v1/work-orders/{workOrder}/estimates` | `EstimatePolicy::view` | Mengambil dokumen estimasi dari suatu Work Order. |
| `POST` | `/api/v1/work-orders/{workOrder}/estimates` | `estimates.create` | Menyusun Estimasi `V1` atau menerbitkan revisi `V2/V3` tanpa menimpa versi lama. |
| `POST` | `/api/v1/estimate-versions/{version}/send` | `estimates.send` | Mengirim versi estimasi dan mengunci WO ke `Menunggu Persetujuan`. |
| `POST` | `/api/v1/estimate-versions/{version}/otp-link` | `estimates.send` | Menerbitkan tautan sementara bertoken acak + kode OTP 6 digit bermasa berlaku. |
| `POST` | `/api/v1/estimate-versions/{version}/decide` | `EstimatePolicy::decidePortal` | Persetujuan/penolakan melalui Portal Pelanggan atau Portal PIC Fleet Manager. |
| `POST` | `/api/v1/estimate-versions/{version}/manual-decision` | `estimates.record_manual_approval` | Pencatatan konfirmasi persetujuan manual SA dengan alasan & media wajib. |
| `POST` | `/api/v1/mechanic-logs/{workLog}/convert-to-estimate` | `estimates.create` | Mengonversi temuan tambahan mekanik menjadi revisi estimasi baru (`V2+`). |
| `GET` | `/api/v1/public/estimate-approvals/{token}` | Publik (`throttle:otp-approval`) | Membaca ringkasan estimasi pada tautan persetujuan sementara. |
| `POST` | `/api/v1/public/estimate-approvals/{token}/verify-otp` | Publik (`throttle:otp-approval`) | Memverifikasi kode OTP 6 digit (maksimal 5 percobaan sebelum terkunci). |
| `POST` | `/api/v1/public/estimate-approvals/{token}/decide` | Publik (`throttle:otp-approval`) | Menyetujui atau menolak estimasi setelah OTP terverifikasi (*single-use*). |

### 1.6 Penugasan Mekanik, Log Kerja & Sinkronisasi Offline (PHASE 2B)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/mechanic-tasks` | `mechanic_tasks.view` | Antrean tugas mekanik (mekanik hanya melihat tugas miliknya sendiri). |
| `POST` | `/api/v1/work-orders/{workOrder}/mechanic-assignments` | `mechanics.assign` | Menugaskan mekanik cabang ke Work Order atau item pekerjaan. |
| `GET` | `/api/v1/work-orders/{workOrder}/mechanic-logs` | `WorkOrderPolicy::view` | Riwayat waktu kerja, foto teknis, dan temuan tambahan mekanik. |
| `POST` | `/api/v1/work-orders/{workOrder}/mechanic-logs` | `mechanic_tasks.execute` | Mencatat `start`, `pause`, `resume`, `complete`, `progress_note`, `additional_finding`, & foto. |
| `POST` | `/api/v1/mechanic-tasks/sync-batch` | `mechanic_tasks.execute` | Sinkronisasi kumpulan draft offline mekanik secara idempoten (`client_draft_uuid`). |

### 1.7 Master Suku Cadang, Inventori, Reservasi, Stock Opname & Transfer Cabang (PHASE 2C)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/sparepart-categories` | `spareparts.view` | Daftar kategori suku cadang tenant. |
| `POST` | `/api/v1/sparepart-categories` | `spareparts.manage` | Membuat kategori suku cadang baru. |
| `GET` | `/api/v1/spareparts` | `spareparts.view` | Katalog suku cadang (cari SKU/barcode/nama + ringkasan stok cabang). |
| `POST` | `/api/v1/spareparts` | `spareparts.manage` | Menambah master suku cadang beserta opsional saldo awal. |
| `GET` | `/api/v1/spareparts/{sparepart}` | `spareparts.view` | Detail suku cadang & rincian stok per cabang. |
| `PUT` | `/api/v1/spareparts/{sparepart}` | `spareparts.manage` | Memperbarui data master suku cadang. |
| `GET` | `/api/v1/inventory` | `spareparts.view` | Daftar inventori cabang (`qty_on_hand`, `qty_reserved`, `qty_available`, filter `low_stock`). |
| `POST` | `/api/v1/inventory/stock-in` | `inventory.manage` | Mencatat stok masuk / saldo awal cabang & memperbarui HPP rata-rata. |
| `POST` | `/api/v1/inventory/stock-out` | `inventory.manage` | Mencatat stok keluar manual (menolak stok tidak cukup / negatif). |
| `GET` | `/api/v1/stock-movements` | `spareparts.view` | Buku besar kartu mutasi stok *immutable*. |
| `GET` | `/api/v1/work-orders/{workOrder}/stock-reservations` | `WorkOrderPolicy::view` | Daftar reservasi & konsumsi suku cadang pada Work Order. |
| `POST` | `/api/v1/work-orders/{workOrder}/stock-reservations` | `inventory.manage` | Reservasi manual suku cadang untuk item Work Order. |
| `POST` | `/api/v1/work-orders/{workOrder}/stock-consumptions` | `inventory.manage` | Pengeluaran/pemakaian fisik suku cadang ke Work Order. |
| `POST` | `/api/v1/stock-reservations/{reservation}/return` | `inventory.manage` | Pengembalian (retur) suku cadang dari WO ke gudang cabang. |
| `GET` | `/api/v1/stock-opnames` | `StockOpnamePolicy::viewAny` | Daftar dokumen Stock Opname cabang. |
| `POST` | `/api/v1/stock-opnames` | `stock_opnames.create` | Mengajukan hasil perhitungan fisik Stock Opname. |
| `GET` | `/api/v1/stock-opnames/{opname}` | `StockOpnamePolicy::view` | Detail dokumen Stock Opname beserta selisih item. |
| `POST` | `/api/v1/stock-opnames/{opname}/decide` | `stock_opnames.approve` | Persetujuan/penolakan Stock Opname oleh Manager/Owner. |
| `GET` | `/api/v1/stock-transfers` | `StockTransferPolicy::viewAny` | Daftar transfer stok antar cabang (`in_transit` / `received`). |
| `POST` | `/api/v1/stock-transfers` | `stock_transfers.create` | Mengirim barang mutasi dari cabang asal ke cabang tujuan (`in_transit`). |
| `GET` | `/api/v1/stock-transfers/{transfer}` | `StockTransferPolicy::view` | Detail dokumen transfer stok antar cabang. |
| `POST` | `/api/v1/stock-transfers/{transfer}/receive` | `stock_transfers.receive` | Konfirmasi penerimaan fisik oleh cabang tujuan (`received`). |

### 1.8 Invoice, Alokasi DP, Pembayaran Kasir, Tempo Manager & Void/Reissue (PHASE 2D)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/invoices` | `InvoicePolicy::viewAny` | Daftar invoice sesuai cabang / pelanggan / armada. |
| `GET` | `/api/v1/invoices/{invoice}` | `InvoicePolicy::view` | Detail invoice, item snapshot, alokasi DP, & riwayat pembayaran. |
| `GET` | `/api/v1/work-orders/{workOrder}/invoices` | `WorkOrderPolicy::view` | Riwayat seluruh invoice (aktif & voided) pada suatu Work Order. |
| `POST` | `/api/v1/work-orders/{workOrder}/invoices` | `invoices.create` | Menerbitkan invoice resmi dari item WO sah & mengalokasikan DP booking otomatis. |
| `POST` | `/api/v1/invoices/{invoice}/allocate-dp` | `invoices.pay` | Menjalankan alokasi sisa DP booking yang sah ke invoice aktif. |
| `POST` | `/api/v1/invoices/{invoice}/payments` | `invoices.pay` | Mencatat pembayaran bertahap, lunas, atau lebih bayar dengan `Idempotency-Key`. |
| `POST` | `/api/v1/invoice-payments/{payment}/refund` | `invoices.pay` | Mencatat refund pembayaran invoice / pengembalian kelebihan bayar. |
| `POST` | `/api/v1/invoices/{invoice}/approve-credit` | `invoices.approve_credit` | Persetujuan pembayaran tempo (piutang) oleh Manager/Owner. |
| `POST` | `/api/v1/invoices/{invoice}/void` | `invoices.void` | Membatalkan invoice salah dengan alasan wajib & opsional terbit ulang (*reissue*). |

### 1.9 Quality Control, Serah Terima, Notifikasi, Armada & Laporan P0 (PHASE 2E)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/work-orders/{workOrder}/qc` | `WorkOrderPolicy::view` | Riwayat pemeriksaan Quality Control pada Work Order. |
| `POST` | `/api/v1/work-orders/{workOrder}/qc` | `qc.execute` | Mencatat checklist QC (`passed` -> otomatis `ready_for_pickup`; `failed_rework` -> kembali `in_progress`). |
| `POST` | `/api/v1/work-orders/{workOrder}/handover` | `work_orders.handover` | Mencatat serah terima kendaraan (wajib lunas/tempo disetujui), update odometer keluar, & menutup WO ke `completed`. |
| `GET` | `/api/v1/notifications` | `notifications.view` | Daftar notifikasi & tautan pesan WhatsApp (`wa.me`) sesuai peran pengguna. |
| `POST` | `/api/v1/notifications` | `notifications.manage` | Membuat notifikasi & tautan pesan WhatsApp dinamis. |
| `POST` | `/api/v1/notifications/{notification}/read` | `notifications.view` | Menandai notifikasi telah dibaca. |
| `GET` | `/api/v1/fleet-companies` | `FleetCompanyPolicy::viewAny` | Daftar perusahaan armada beserta ringkasan jumlah unit & WO. |
| `POST` | `/api/v1/fleet-companies` | `fleet.manage` | Mendaftarkan perusahaan armada baru beserta limit kredit & batas approval PIC. |
| `GET` | `/api/v1/fleet-companies/{fleetCompany}` | `FleetCompanyPolicy::view` | Detail armada, daftar unit, PIC, serta rekap tagihan per unit & gabungan. |
| `PUT` | `/api/v1/fleet-companies/{fleetCompany}` | `fleet.manage` | Memperbarui profil, limit kredit, termin, & batas persetujuan perusahaan armada. |
| `POST` | `/api/v1/fleet-companies/{fleetCompany}/pics` | `fleet.manage` | Mengatur wewenang akun `pic_approver` / `viewer` / `driver` & limit personal PIC. |
| `POST` | `/api/v1/fleet-companies/{fleetCompany}/vehicles` | `fleet.manage` | Menautkan unit kendaraan ke perusahaan armada. |
| `GET` | `/api/v1/reports/summary` | `reports.view` | Mengambil 7 laporan operasional & keuangan P0 terisolasi per tenant & cabang. |
| `GET` | `/api/v1/reports/export` | `reports.view` | Mengekspor laporan operasional ke berkas CSV kompatibel Excel. |

### 1.10 Outbox Riwayat Servis & Webhook Payment Gateway Sandbox (PHASE 2G)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `POST` | `/api/v1/webhooks/payment-gateway/sandbox` | Publik (HMAC-SHA256) | Menerima callback status pembayaran DP sandbox secara terverifikasi & idempoten. |
| `GET` | `/api/v1/integrations/outbox` | `integrations.view` | Daftar antrean outbox pengiriman riwayat servis Work Order selesai. |
| `POST` | `/api/v1/integrations/outbox/{outbox}/retry` | `integrations.manage` | Memicu pengiriman ulang manual item outbox yang tertunda/gagal. |

### 1.11 Manajemen Pembelian Barang: Pemasok, PO & Penerimaan GRN (PHASE 2H)
| Method | Endpoint | Hak Akses | Deskripsi |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/v1/suppliers` | `purchasing.view` | Daftar perusahaan pemasok suku cadang tenant. |
| `POST` | `/api/v1/suppliers` | `purchasing.create` | Mendaftarkan pemasok baru. |
| `GET` | `/api/v1/purchase-orders` | `PurchaseOrderPolicy::viewAny` | Daftar pesanan pembelian (PO) cabang. |
| `POST` | `/api/v1/purchase-orders` | `purchasing.create` | Menerbitkan Purchase Order (PO) baru ke pemasok. |
| `GET` | `/api/v1/purchase-orders/{purchaseOrder}` | `PurchaseOrderPolicy::view` | Detail PO beserta riwayat dokumen penerimaan barang (GRN). |
| `POST` | `/api/v1/purchase-orders/{purchaseOrder}/receive` | `PurchaseOrderPolicy::receive` | Mencatat penerimaan barang GRN penuh/bertahap, menambah stok cabang, & memperbarui HPP. |
