# PHASE 8 — OPTIMIZATION BACKLOG (PRIORITIZED)
## Bengkel Management System (BMS SaaS)

| ID | Inisiatif | Prioritas | Estimasi Kompleksitas | Risiko | Acceptance Criteria (AC) |
|---|---|---|---|---|---|
| **OPT-01** | **Go-Live Pilot Operasional & Pengumpulan Baseline Produksi 30–90 Hari** | **P0 (Wajib Pertama)** | Sedang | Rendah | >= 1 bengkel pilot (2 cabang) beroperasi 30 hari penuh; metrik `PlatformUsageAnalyticsService` & `pilot:reconcile` = PASS (0 selisih). |
| **OPT-02** | **Tampilan Web/Flutter untuk V2-12, V2-13, V2-14, & V2-16 (terkendali Feature Flag)** | **P1** | Sedang (`5–8 hari`) | Rendah | UI hanya tampil bila feature flag tenant aktif; mekanik bisa memberi feedback AI di Flutter/Web; nol `<input type="number">` mentah. |
| **OPT-03** | **Perbandingan Antarperiode Analisis Armada & Ekspor PDF/XLSX V2-13** | **P1** | Kecil (`2–3 hari`) | Rendah | Menampilkan delta biaya & downtime valid periode ini vs periode lalu tanpa mengarang downtime yang tidak lengkap. |
| **OPT-04** | **Integrasi Akuntansi (Jurnal / Accurate) via Outbox Adapter** | **P1** *(jika diminta bengkel)* | Besar (`10–15 hari`) | Sedang | 100% invoice sah, pembayaran, & refund tersinkron idempoten tanpa jurnal ganda; nol integrasi DB langsung. |
| **OPT-05** | **Async Heavy Export Queue + S3 Private Storage + Redis Driver** | **P2** *(saat > 30–50 tenant)* | Sedang (`4–6 hari`) | Rendah | Ekspor > 5.000 baris selesai via queue tanpa timeout HTTP; file privat terisolasi di S3. |
| **OPT-06** | **Refaktor Modular `ReportingService` (951 baris) & `InvoiceService` (931 baris)** | **P2** *(Tech Debt)* | Sedang (`4–5 hari`) | Sedang | Pemecahan kelas tanpa mengubah API contract; seluruh `61+` regression test lulus 100%. |
| **OPT-07** | **Partner API & Outbound Webhook Subscription Portal** | **P3** *(setelah ada mitra nyata)* | Besar (`10–14 hari`) | Tinggi | OAuth2/API key scoped per tenant, HMAC signing, retry/DLQ, sandbox, & security review lulus sebelum dibuka. |
