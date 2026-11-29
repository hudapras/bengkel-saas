# PHASE 4 — CHANGELOG
## Bengkel Management System (BMS SaaS)

### Added
- **Phase 4A — Quality Control (`F-08`)**:
  - Konfigurasi kewajiban QC & template checklist per jenis kendaraan (`tenant_vehicle_types.qc_required`, `qc_checklist_config`).
  - Snapshot template checklist historis (`checklist_template_snapshot`), nomor percobaan pemeriksaan ulang (`attempt_number`), foto per item pemeriksaan, serta pengembalian tugas rework ke mekanik di Web dan Flutter.
- **Phase 4A — Purchasing & Minimum Stock Alert (`F-10`)**:
  - Siklus penuh Purchase Order (`draft` → `submitted` → `approved` → `ordered` → `partially_received` → `received` | `cancelled`).
  - Goods Receipt (GRN) ber-`idempotency_key`, lampiran surat jalan, pemisahan barang rusak/kurang (`qty_damaged`, `qty_short`), retur pembelian ke pemasok (`purchase_return`), serta peringatan stok minimum tanpa pembuatan PO otomatis.
- **Phase 4B — Service Reminder (`F-13`) & Advanced Reporting (`F-20`)**:
  - Penjadwalan otomatis pengingat servis berkala saat Work Order selesai, pencatatan consent/opt-out komunikasi pelanggan, serta command harian `reminders:process-due`.
  - Laporan Laba Kotor Suku Cadang (HPP historis & pengurangan retur WO), Laporan Nilai Stok (termasuk item saldo nol), Laporan Produktivitas Mekanik (termasuk rework QC), serta generator ekspor native Excel (`.xlsx`) dan PDF (`.pdf`) di `ReportExportService`.
- **Phase 4C — Advanced Fleet Management (`F-25`)**:
  - Struktur divisi perusahaan armada (`fleet_divisions`), riwayat penempatan unit yang immutable (`fleet_vehicle_placement_histories`), Multi-Tier Approval bertingkat (`fleet_approval_tiers`, `estimate_tier_approvals`), Monthly Billing Statement read-only (+ ekspor `.xlsx`/`.pdf`), dan Laporan Biaya per Kendaraan.
- **Phase 4D — Service Warranty (`F-15`)**:
  - Pengaturan kebijakan garansi (`tenant_warranty_settings`), sertifikat garansi per WO (`service_warranties`), alur klaim (`warranty_claims`) dengan alasan wajib penolakan, serta Work Order Rework (`is_warranty_rework`) dengan akuntansi `internal_rework_cost` terpisah dari pendapatan.
- **Phase 4E — Automatic WhatsApp Business API Adapter (`F-21`)**:
  - `WhatsAppProviderInterface` (`SandboxWhatsAppProvider` & `HttpWhatsAppCloudProvider`), antrean `SendWhatsAppMessageJob` dengan retry terbatas & `idempotency_key`, manajemen 8 event template Bahasa Indonesia, serta webhook HMAC-SHA256 dan pemrosesan opt-out `STOP`/`BERHENTI`.
- **Phase 4F — Online Invoice Payment (`F-22`)**:
  - Perluasan konektor tunggal `PaymentGatewayInterface` / `SandboxPaymentGatewayProvider` untuk mendukung pembayaran online Invoice penuh & parsial, rekonsiliasi webhook idempoten, pencatatan kelebihan bayar atas pembayaran terlambat, serta refund online.
