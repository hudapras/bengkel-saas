# PHASE 4C — ADVANCED FLEET MANAGEMENT (F-25)
## Bengkel Management System (BMS SaaS)

**Status Subfase**: `COMPLETED` (Terverifikasi Otomatis)

---

## 1. Struktur Divisi & Riwayat Penempatan Kendaraan (`fleet_divisions` & `fleet_vehicle_placement_histories`)

1. **Master Divisi Perusahaan Armada**:
   - Tabel `fleet_divisions` (`code`, `name`, `description`, `is_active`, unik per `[fleet_company_id, code]`).
   - Pengguna armada (`fleet_users.fleet_division_id`) dapat ditempatkan pada divisi tertentu (otomatis membatasi akses persetujuan estimasi dan pembacaan laporan hanya ke divisi tersebut) maupun lintas seluruh divisi perusahaan (`NULL`).
2. **Penempatan & Mutasi Divisi Kendaraan**:
   - Kolom `vehicles.fleet_division_id` menautkan unit ke divisi aktif.
   - Setiap penempatan awal atau perpindahan divisi otomatis mencatat baris permanen di `fleet_vehicle_placement_histories` (`from_division_id`, `to_division_id`, `changed_by`, `notes`, `changed_at`) yang memblokir operasi `updating` dan `deleting` pada level model.

---

## 2. Multi-Tier Configurable Approval (`fleet_approval_tiers` & `estimate_tier_approvals`)

1. **Konfigurasi per Perusahaan Armada**:
   - Tabel `fleet_approval_tiers` menyimpan `tier_level` (1..5), `tier_name`, `min_amount`, `max_amount`, dan opsional `approver_user_id`.
2. **Aturan Eksekusi Bertingkat (`EstimateApprovalService`)**:
   - Sistem menentukan seluruh level wajib dari `tier_level` terendah sampai level yang mencakup `grand_total` estimasi.
   - **Larangan Melompati Level**: Jika Tahap 1 belum disetujui, pejabat Tahap 2 ditolak (`403`) saat mencoba melompati urutan. Jalur OTP tunggal maupun konfirmasi manual satu langkah Service Advisor juga diblokir agar tidak melompati urutan multi-tier.
   - **Isolasi Wewenang**: Akun `viewer`/`driver`, akun nonaktif, akun divisi berbeda, atau akun selain `approver_user_id` yang ditetapkan ditolak.
   - **Aktivasi Izin Kerja & Reservasi Stok Hanya Setelah Tahap Final**: Selama masih ada level persetujuan di atasnya yang belum terpenuhi, status versi estimasi tetap `sent` (`waiting_approval`), `has_approved_estimate` tetap `false`, dan stok suku cadang belum direservasi. Baru ketika level wajib tertinggi menyetujui, versi berubah menjadi `approved` dan reservasi stok dijalankan.
   - **Immutability & Revisi Versi Baru**: `EstimateTierApproval` dan `EstimateApproval` memblokir perubahan/penghapusan. Saat revisi `V2` dibuat, persetujuan bertingkat dievaluasi ulang dari awal untuk `V2` tanpa menghapus jejak `V1`.

---

## 3. Monthly Billing Statement & Laporan Biaya per Kendaraan

1. **Monthly Billing Statement (`FleetService::buildMonthlyBillingStatement`)**:
   - Mengelompokkan invoice sah (`status != 'voided'`) pada periode `YYYY-MM` dan opsional divisi tanpa membuat duplikasi invoice ataupun mengubah dokumen invoice asli.
   - Menyajikan rincian nilai jasa, suku cadang, diskon, pajak, total tagihan, pembayaran, alokasi DP, sisa piutang, jumlah invoice lewat jatuh tempo (`is_overdue`), serta ekspor native Excel (`.xlsx`) dan PDF (`.pdf`).
2. **Laporan Biaya per Kendaraan (`FleetService::buildVehicleCostReport`)**:
   - Merangkum total biaya servis, riwayat WO, porsi biaya jasa vs suku cadang, periode, divisi, dan status pembayaran per unit dengan penegakan hak akses perusahaan & divisi (`assertAuthorizedForFleetDivision`).
