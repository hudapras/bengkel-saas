# PHASE 4 — RELEASE CHECKLIST
## Bengkel Management System (BMS SaaS)

**Keputusan Kesiapan Akhir**: **`READY FOR STAGING`**

> Catatan Jujur: Keputusan akhir ditetapkan sebagai **`READY FOR STAGING`** (bukan `READY FOR PRODUCTION`) karena pelaksanaan operasional pilot nyata dengan persetujuan pemilik bengkel (kriteria akhir Phase 3) serta kredensial akun produksi live WhatsApp Business API (Meta/BSP) dan Payment Gateway merchant produksi masih harus dikonfigurasi pada server produksi aktual sebelum peluncuran publik.

---

## Checklist Verifikasi Kesiapan Phase 4

| No | Kriteria Pemeriksaan | Status | Keterangan |
|---|---|---|---|
| 1 | Seluruh fitur P0 (Phase 1–3) tetap berfungsi tanpa regresi | **PASS** | Diverifikasi melalui eksekusi penuh automated test suite |
| 2 | Phase 4A — Quality Control (`F-08`) & Purchasing + Low-Stock Alert (`F-10`) | **PASS** | Web, API, Mobile Rework Banner, & regression test lulus |
| 3 | Phase 4B — Service Reminder (`F-13`) & Advanced Reporting + `.xlsx`/`.pdf` (`F-20`) | **PASS** | Scheduler `reminders:process-due`, consent opt-out, HPP historis, ekspor biner OpenXML & PDF lulus |
| 4 | Phase 4C — Advanced Fleet Management (`F-25`) | **PASS** | Divisi, riwayat penempatan immutable, Multi-Tier Approval, Monthly Statement, & Vehicle Cost Report lulus |
| 5 | Phase 4D — Service Warranty (`F-15`) | **PASS** | Kebijakan konfigurabel, klaim, alasan wajib penolakan, Rework WO Rp 0 pelanggan & beban internal terpisah lulus |
| 6 | Phase 4E — Automatic WhatsApp Adapter (`F-21`) | **PASS (SANDBOX)** | Queue, bounded retry, idempotency, HMAC webhook, & opt-out terverifikasi di Sandbox Adapter |
| 7 | Phase 4F — Online Invoice Payment (`F-22`) | **PASS (SANDBOX)** | Konektor tunggal bersama DP Booking, full/parsial, late overpayment, & refund terverifikasi di Sandbox Gateway |
| 8 | Standar UI/UX Liquid Glass & Nol `<input type="number">` mentah | **PASS** | Seluruh input nominal/angka menggunakan `<x-ui.number-input>` berformat Indonesia |
| 9 | Analisis Statis & Test Aplikasi Mobile Flutter | **PASS** | `flutter analyze` bersih (0 issue) & widget test lulus |
| 10 | Build Aset Produksi Vite (`npm run build`) | **PASS** | Bundle CSS Tailwind v4 & JS Alpine terkompilasi bersih |
| 11 | Persetujuan Pilot Lapangan Pemilik Bengkel & Kredensial Live WA/PG | **PENDING EXTERNAL** | Syarat administratif & operasional eksternal sebelum transisi `READY FOR STAGING` → Production |
