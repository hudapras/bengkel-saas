# PHASE 7D — AI ASSISTANT EVALUATION & SAFETY FEASIBILITY REPORT (V2-14)
## Bengkel Management System (BMS SaaS)

**Status Fitur**: **`FEASIBILITY PASSED (SANDBOX / FEATURE-FLAGGED)`** | **`BLOCKED (PRODUCTION — MENUNGGU PROVIDER DPA & EVALUASI KUALITAS LIVE)`**

---

## 1. Ruang Lingkup & Batasan Keselamatan Wajib

Fitur Bantuan AI dibatasi **khusus sebagai asisten baca & rekomendasi** untuk:
1. Merangkum keluhan pelanggan pada Work Order.
2. Merangkum riwayat servis kendaraan sebelumnya (berbasis `vehicles.id`).
3. Memberikan saran pemeriksaan awal untuk membantu mekanik memahami konteks kendaraan.

**Guardrail Keselamatan Mutlak**:
- Setiap keluaran wajib memuat label eksplisit **`SARAN AI — WAJIB DIEVALUASI MEKANIK`**.
- AI **TIDAK MEMILIKI** izin atau kode mutasi terhadap `work_orders`, `estimates`, `invoices`, `branch_inventories`, maupun `status` pekerjaan.
- Mekanik dapat mengabaikan saran AI sepenuhnya dan mencatat feedback terstruktur: **`accepted`**, **`rejected`**, atau **`corrected`** (dengan catatan koreksi) pada tabel audit `ai_assistant_suggestions` untuk evaluasi kualitas berkelanjutan.

---

## 2. Privasi & Minimisasi Data

- **Data yang Dikirim (Minimum Necessary)**: Merek, model, tahun, jenis kendaraan, odometer, keluhan teknis WO, dan ringkasan deskripsi teknis riwayat WO terdahulu.
- **Data Pribadi yang DISENSOR / TIDAK DIKIRIM**: Nama pelanggan, nomor telepon, alamat rumah, email, NPWP, nomor kartu/rekening, dan rincian tagihan/harga.
- **Provider & Retensi**: Menggunakan pola adapter (`AiAssistantProviderInterface`) dengan `SandboxRuleBasedAiProvider` untuk dev/staging (zero data keluar ke pihak ketiga) dan adapter HTTP opsional di masa depan. Data tenant **dilarang** digunakan untuk melatih model AI bersama tanpa perjanjian pemrosesan data (DPA) dan persetujuan tertulis pemilik tenant.
- **Kontrol Aktivasi**: Dikendalikan oleh feature flag per tenant `v2_ai_assistant` (default `false`).
