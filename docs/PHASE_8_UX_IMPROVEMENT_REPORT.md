# PHASE 8G — UX & WORKFLOW REFINEMENT REPORT
## Bengkel Management System (BMS SaaS)

---

## Rencana Penyederhanaan Alur Kerja & Usability Testing (Pasca Pilot)

| Area Alur Kerja | Kondisi Saat Ini | Usulan Penyempurnaan Prioritas | Peran Uji Usability |
|---|---|---|---|
| **Penerimaan Kendaraan & Check-in** | `GET /api/v1/quick-lookup` siap; check-in foto kategori sudah aktif. | Integrasikan autocomplete `quick-lookup` langsung pada form Check-in & Booking Web agar resepsionis cukup ketik 3 huruf plat nomor. | Service Advisor, Admin Cabang |
| **Estimasi, Persetujuan, & AI** | Estimasi berversi + OTP + Multi-Tier + AI Advisory API (`V2-14`) siap. | Tampilkan panel **"Saran Awal AI (Baca-Saja)"** dengan 3 tombol cepat (`Terima`, `Tolak`, `Koreksi`) pada detail WO & layar mekanik Flutter saat `v2_ai_assistant` aktif. | Mekanik, Service Advisor |
| **Gudang, Barcode/QR, & Stok** | PO, GRN, Opname, & `V2-12` Forecast API siap. | Tambahkan scan QR/Barcode SKU pada penerimaan GRN & pengambilan part WO untuk mempercepat input gudang. | Staff Gudang |
| **Analisis Armada (`V2-13`)** | Endpoint API `V2-13` siap dengan flag `data_incomplete`. | Tampilkan tab ringkas **Analitik & Downtime Armada** pada `/fleet-companies/{id}` saat `v2_fleet_analytics` aktif. | Fleet Manager, Owner |
| **Poin, Voucher, & Prabayar** | Belum tersedia di PRD V1. | **Ditunda** sampai ada permintaan bisnis nyata; jangan memperumit layar kasir saat ini. | Kasir, Owner |
