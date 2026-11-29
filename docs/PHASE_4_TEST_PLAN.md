# PHASE 4 — TEST PLAN & AUTOMATED VERIFICATION MATRIX
## Bengkel Management System (BMS SaaS)

---

## 1. Strategi Pengujian Phase 4

Seluruh fitur lanjutan P1 & P2 diuji melalui **Feature/Integration Test otomatis berbasis database nyata (`RefreshDatabase`)**, analisis statis Flutter (`flutter analyze`), widget test Flutter (`flutter test`), kompilasi aset frontend (`npm run build`), serta regresi penuh atas seluruh suite Phase 1, Phase 2, dan Phase 3.

---

## 2. Matriks Cakupan Pengujian Phase 4

| Subfase | File Test Otomatis | Skenario Positif, Negatif, & Keamanan yang Diverifikasi |
|---|---|---|
| **Phase 4A** (`F-08` & `F-10`) | `tests/Feature/Phase4A/QualityControlAndPurchasingAdvancedTest.php` | Konfigurasi checklist QC per jenis kendaraan, snapshot historis tak berubah saat template diubah, QC wajib memblokir `ready_for_pickup`, QC gagal memicu tugas rework mekanik tanpa mengubah estimasi disetujui, PO penuh (`draft`→`submitted`→`approved`→`ordered`→`partially_received`→`received`), idempotensi GRN, eksklusi barang rusak (`qty_damaged`) dari saldo stok, retur ke supplier (`purchase_return`), & peringatan stok minimum tanpa membuat PO otomatis. |
| **Phase 4B** (`F-13` & `F-20`) | `tests/Feature/Phase4B/ServiceReminderAndAdvancedReportingTest.php` | Penjadwalan otomatis pengingat servis saat WO selesai, odometer `0` tidak mengarang target km palsu (`null`), command terjadwal `reminders:process-due` bebas duplikasi pengiriman, penghormatan opt-out komunikasi pelanggan, laporan laba kotor suku cadang berlabel jujur (`Bukan Laba Bersih`) dengan HPP historis + pengurangan retur WO, laporan nilai stok menampilkan item bersaldo `0`, produktivitas mekanik dengan angka rework QC, serta ekspor native `.xlsx` & `.pdf` terisolasi antar-tenant. |
| **Phase 4C** (`F-25`) | `tests/Feature/Phase4C/AdvancedFleetManagementTest.php` | Master divisi perusahaan armada, mutasi divisi kendaraan dengan riwayat `FleetVehiclePlacementHistory` yang memblokir `updating`/`deleting`, Multi-Tier Approval berurutan (pejabat Tahap 2 ditolak `403` bila melompati Tahap 1, driver ditolak `403`, izin kerja & reservasi stok tertahan hingga tahap akhir, revisi V2 mewajibkan persetujuan ulang), Monthly Billing Statement read-only tanpa duplikasi/mutasi invoice (+ ekspor `.xlsx`/`.pdf`), serta laporan biaya per kendaraan terisolasi per divisi. |
| **Phase 4D** (`F-15`) | `tests/Feature/Phase4D/ServiceWarrantyAndReworkClaimTest.php` | Kebijakan garansi tanpa klausa hukum rekaan (`NULL` awal), penerbitan garansi saat WO selesai, penolakan klaim di luar batas odometer/masa aktif, penolakan klaim tanpa alasan wajib ditolak (`422`), pembuatan Rework WO terhubung ke `origin_work_order_id` dengan beban pelanggan `Rp 0`, pencegahan invoice Rp 0 agar tidak menggandakan pendapatan, serta pencatatan beban internal `internal_rework_cost` secara terpisah. |
| **Phase 4E** (`F-21`) | `tests/Feature/Phase4E/WhatsAppAdapterQueueAndWebhookTest.php` | Kredensial `api_token` & `webhook_secret` terenkripsi dan tidak bocor di JSON API/Flutter, pengiriman via Queue (`SendWhatsAppMessageJob`) berstatus jujur `queued` sebelum dikonfirmasi provider, idempotency key mencegah pengiriman ganda, bounded retry berhenti pada `max_attempts`, template `rejected` ditangani bersih, verifikasi HMAC-SHA256 webhook (`401` jika salah), progresi status `sent`→`delivered`→`read`, serta balasan `BERHENTI` memicu opt-out pelanggan. |
| **Phase 4F** (`F-22`) | `tests/Feature/Phase4F/OnlineInvoicePaymentGatewayTest.php` | Penggunaan konektor `PaymentGatewayInterface` yang sama dengan DP Booking, sesi pembayaran online parsial & penuh ber-idempotency, rollback bersih saat error jaringan provider, penanganan status `failed` & `expired`, penolakan signature palsu (`401`), deduplikasi webhook berulang, pembayaran masuk terlambat pasca pelunasan kasir tercatat jujur sebagai `overpayment_amount`, serta refund pembayaran online melalui gateway. |
| **Regresi Phase 1–3** | Seluruh `tests/Feature/*` & `tests/Unit/*` | Menjamin nol regresi pada multi-tenancy, RBAC, booking/DP, check-in, estimasi OTP, mekanik offline sync, inventori, kasir/invoice, sinkronisasi riwayat kendaraan, dan backup/restore pilot. |
