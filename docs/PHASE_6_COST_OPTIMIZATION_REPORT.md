# PHASE 6H — COST OPTIMIZATION REPORT
## Bengkel Management System (BMS SaaS)

**Prinsip Wajib**: Penghematan biaya **tidak boleh** menurunkan keamanan, ketersediaan (availability >= 99,5%), maupun mengurangi retensi backup tanpa persetujuan dan analisis risiko.

---

## 1. Struktur Komponen Biaya & Estimasi per Kelompok Penggunaan

*(Estimasi indikatif berbasis harga pasar cloud regional Asia Tenggara/Jakarta; angka aktual wajib direkonsiliasi terhadap tagihan bulanan cloud/BSP setelah produksi berjalan)*:

| Komponen Biaya | Skala Pilot (1–5 Bengkel) | Skala Growth (20–50 Bengkel) | Peluang Penghematan Aman |
|---|---|---|---|
| **Compute (App + Worker + Scheduler)** | 1× VPS 4 vCPU / 8 GB RAM (~Rp 600rb–900rb/bln) | 2× App + 1× Worker + Managed Redis (~Rp 2,5jt–4jt/bln) | Aktifkan PHP OPcache + `config:cache`/`route:cache`; pisahkan worker hanya saat utilisasi CPU > 65%. |
| **Database (MySQL 8.0)** | Co-located / Managed Small (~Rp 500rb–1jt/bln) | Managed MySQL 4 vCPU / 16 GB RAM (~Rp 2jt–3,5jt/bln) | 6 indeks komposit Phase 5E menekan *full table scan* sehingga mencegah upgrade CPU DB terlalu dini. |
| **Storage & Bandwidth (Foto/Dokumen)** | Disk lokal / S3 50 GB (~Rp 50rb–150rb/bln) | S3 Object Storage 500 GB (~Rp 300rb–600rb/bln) | Kompresi WebP/JPEG foto check-in & QC di sisi klien (hemat 50–70% ukuran tanpa menghilangkan detail visual). |
| **Backup & DR** | Storage backup harian retensi 14–30 hari (~Rp 100rb/bln) | S3 Glacier/Infrequent Access (~Rp 250rb/bln) | Gunakan lifecycle tiering arsip dingin (cold storage) tanpa memotong masa retensi 14–30 hari. |
| **WhatsApp Business API** | Berbasis percakapan (~Rp 400–Rp 1.000/percakapan) | Tergantung volume WO/bln | **Penghematan terbesar**: gunakan notifikasi **In-App + Email** untuk informasi non-kritis dan cadangkan WhatsApp otomatis untuk momen berdampak tinggi (OTP/Estimasi, Siap Diambil, Invoice), serta hormati opt-out pelanggan. |
| **Payment Gateway** | MDR ditanggung merchant bengkel (*Direct Merchant Settlement*) | Sama | Platform SaaS **tidak** menanggung biaya MDR transaksi servis pelanggan bengkel. |
| **Email / OTP & Monitoring** | SMTP transaksional + `/platform/monitoring` internal (~Rp 150rb/bln) | SMTP tier menengah + log aggregator (~Rp 500rb/bln) | Memanfaatkan dashboard observability internal mengurangi kebutuhan langganan APM mahal di fase awal. |

---

## 2. Estimasi Biaya Infrastruktur per Tenant
- **Skala Pilot (5 tenant)**: ~Rp 250.000 – Rp 400.000 / tenant / bulan *(di luar kuota pesan WhatsApp berbayar yang dapat dibebankan sesuai pemakaian paket)*.
- **Skala Growth (50 tenant)**: ~Rp 110.000 – Rp 180.000 / tenant / bulan berkat efisiensi arsitektur *shared multi-tenant single database* dengan isolasi `tenant_id` yang ketat.
