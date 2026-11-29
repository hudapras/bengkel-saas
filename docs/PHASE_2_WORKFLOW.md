# Alur Kerja Operasional (Workflow) — PHASE 2A

Dokumen ini memetakan alur kerja terintegrasi dari **Booking → Pembayaran DP → Vehicle Check-in & Inspeksi → Pembuatan & Transisi Status Work Order**.

---

## 1. Alur End-to-End Booking hingga Work Order

```mermaid
flowchart TD
    Start(["Pelanggan / Service Advisor"]) --> Mode{"Jalur Penerimaan"}
    Mode -->|"Booking Terjadwal"| CheckSlot["Kunci & Validasi Kapasitas Slot Cabang<br/>(SELECT ... FOR UPDATE pada booking_slots)"]
    Mode -->|"Walk-in (Tanpa/Dengan Data Lama)"| WalkIn["Registrasi Cepat Pelanggan/Kendaraan (Bila Baru)<br/>+ Buat Booking Walk-in"]

    CheckSlot --> DpPolicy{"Kebijakan DP Tenant"}
    WalkIn --> DpPolicy

    DpPolicy -->|"Tanpa DP / DP Opsional"| WaitConf["Status: Menunggu Konfirmasi / Terkonfirmasi"]
    DpPolicy -->|"DP Wajib"| WaitDp["Status: Menunggu DP<br/>(Slot Ditahan hingga dp_hold_expires_at)"]

    WaitDp --> PayMethod{"Metode Bayar DP"}
    PayMethod -->|"Tunai di Kasir/SA"| DpSuccess["DP Status: Success<br/>(Dicatat sebagai Titipan Uang Muka)"]
    PayMethod -->|"Upload Bukti Transfer Manual"| WaitVerif["DP Status: Menunggu Verifikasi<br/>(Slot TIDAK Dilepas Otomatis!)"]
    WaitVerif -->|"Kasir/Owner Verifikasi Sah"| DpSuccess
    WaitVerif -->|"Bukti Ditolak"| DpFailed["DP Status: Failed (Tetap Menunggu DP Valid)"]
    WaitDp -->|"Lewat Batas Waktu & Tanpa Bukti Verifikasi"| Expired["Booking Status: Kedaluwarsa (Slot Dilepas)"]

    DpSuccess --> Confirmed["Booking Status: Terkonfirmasi"]
    WaitConf --> Confirmed

    Confirmed --> CheckIn["Vehicle Check-in & Inspeksi Awal<br/>(Snapshot Checklist Jenis Kendaraan + Foto 7 Sudut + Odometer)"]
    CheckIn --> OdoCheck{"Odometer < Sebelumnya?"}
    OdoCheck -->|"Ya"| FlagOdo["Tandai Perlu Pemeriksaan Fisik + Audit Log"]
    OdoCheck -->|"Tidak"| SyncOdo["Kirim/Antrekan Sinkronisasi Odometer"]
    FlagOdo --> CreateWO["Konversi 1:1 Menjadi Work Order<br/>(Booking -> Check-in, WO -> Check-in)"]
    SyncOdo --> CreateWO
```

---

## 2. State Machine Work Order (9 Status Resmi)

`WorkOrderStateMachine` mengawal setiap perpindahan status secara ketat di sisi backend:

| Status Saat Ini | Kode | Transisi Valid Berikutnya | Syarat Wajib Backend (Gate) |
| :--- | :--- | :--- | :--- |
| **1. Booking** | `booking` | `checked_in`, `cancelled` | Kendaraan telah melewati proses check-in cabang. |
| **2. Check-in** | `checked_in` | `waiting_approval`, `cancelled` | Service Advisor telah melengkapi rincian pekerjaan/estimasi awal. |
| **3. Menunggu Persetujuan** | `waiting_approval` | `in_progress`, `waiting_parts`, `cancelled` | **Wajib memiliki persetujuan estimasi sah (`has_approved_estimate = true`)** sebelum masuk `in_progress` atau `waiting_parts`. |
| **4. Dikerjakan** | `in_progress` | `waiting_approval`, `waiting_parts`, `qc`, `cancelled` | Jika ada item tambahan menaikkan biaya, kembali ke `waiting_approval`. Masuk `qc` bila pengerjaan selesai. |
| **5. Menunggu Suku Cadang** | `waiting_parts` | `in_progress`, `waiting_approval`, `cancelled` | Kembali ke `in_progress` setelah suku cadang tersedia. |
| **6. QC (Quality Control)** | `qc` | `ready_for_pickup`, `in_progress` | Masuk `ready_for_pickup` **hanya jika `qc_passed = true`**. Jika gagal QC, dikembalikan ke `in_progress` (rework). |
| **7. Siap Diambil** | `ready_for_pickup` | `completed` | **Wajib serah terima tercatat (`handover_at`) DAN invoice lunas atau pembayaran tempo disetujui Manager**. |
| **8. Selesai** | `completed` | *(Terminal)* | Tidak dapat diubah lagi. Memicu sinkronisasi riwayat servis kendaraan. |
| **9. Dibatalkan** | `cancelled` | *(Terminal)* | Wajib menyertakan alasan pembatalan; riwayat WO tetap tersimpan utuh. |
