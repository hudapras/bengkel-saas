# PHASE 7E — OBD/IoT & GPS DEVICE FEASIBILITY REPORT (V2-15)
## Bengkel Management System (BMS SaaS)

**Status Fitur**: **`BLOCKED (DITUNDA — BELUM LOLOS UJI KELAYAKAN HARDWARE, VENDOR, BIAYA, & CONSENT)`**

---

## 1. Hasil Evaluasi Prasyarat Sebelum Implementasi

| Prasyarat Wajib Tahap E | Kondisi Aktual | Status |
|---|---|---|
| **Jenis Kendaraan Sasaran** | Bengkel melayani campuran mobil penumpang (OBD-II) & truk/armada niaga (J1939/CAN-Bus) serta motor (non-OBD standar) — tidak ada satu perangkat universal untuk semua jenis. | **UNDECIDED** |
| **Perangkat Kompatibel & Vendor Siap** | Belum ada vendor dongle OBD-II / GPS tracker yang dipilih, diuji stabilitas pembacaannya, maupun menyepakati kontrak SLA & protokol webhook/MQTT. | **BLOCKED** |
| **Biaya Perangkat, Konektivitas SIM, & Pemeliharaan** | Estimasi biaya perangkat (~Rp 500rb–Rp 1,5jt/unit) + pulsa/data IoT (~Rp 25rb–Rp 60rb/unit/bulan) + pemasangan belum disetujui Pemilik Produk maupun pelanggan armada. | **BLOCKED** |
| **Persetujuan Privasi & Lokasi (GPS Consent)** | Data GPS bersifat sangat sensitif (lokasi real-time pengemudi/pemilik). Belum ada kebijakan retensi lokasi, dasar hukum persetujuan eksplisit pemilik kendaraan, maupun mekanisme pencabutan izin. | **BLOCKED** |

---

## 2. Keputusan & Rekomendasi

Sesuai aturan Tahap E (*"Jika tidak lolos, dokumentasikan hasil dan tunda implementasi"*):
1. **Keputusan**: Implementasi integrasi perangkat OBD/IoT & GPS dinyatakan **`BLOCKED`** dan **ditunda** hingga (a) segmen kendaraan sasaran ditetapkan (mis. khusus armada B2B logistik), (b) 1 vendor perangkat lulus uji stabilitas & akurasi odometer/DTC selama minimal 14 hari pada >= 5 kendaraan uji, (c) total biaya kepemilikan disetujui Pemilik Produk, dan (d) formulir persetujuan lokasi (GPS opt-in) siap.
2. **Catatan Arsitektur**: Jika di kemudian hari dilanjutkan, perangkat wajib terhubung ke `vehicles.id` melalui hub **Aplikasi Manajemen Kendaraan** (bukan menimpa langsung jadwal servis/WO bengkel tanpa konfirmasi), dilengkapi validasi timestamp, deduplikasi event, dan proteksi anomali odometer.
