# Dokumentasi Aplikasi Mobile Flutter — PHASE 2F (`mobile/`)

Aplikasi mobile resmi **Bengkel Management System** dibangun pada direktori `mobile/` menggunakan **Flutter `3.29.3` (Dart `3.7.2`)** untuk Android & iOS, mengusung tema visual **iOS Liquid Glass** berbahasa Indonesia serta terhubung langsung ke REST API Laravel Sanctum (`/api/v1`).

---

## 1. Struktur Modul (`mobile/lib/`)

- `core/glass_theme.dart` — Sistem desain *Liquid Glass* (`BackdropFilter` kaca buram translusen, *specular highlight border*, kartu `GlassCard`, `GlassBadge`, dan `LiquidGlassScaffold`).
- `core/indonesian_format.dart` — Standarisasi nominal Rupiah (`Rp 1.250.000`), pemisah ribuan titik otomatis saat mengetik (`IndonesianNumberInputFormatter`), serta petunjuk besaran real-time (`150 rb`, `1,5 jt`) pada `IndonesianNumberField` agar pengguna mobile tidak pernah salah ketik kelebihan angka nol (`0`).
- `api/bms_api_client.dart` — HTTP client terautentikasi Sanctum Bearer Token dengan dukungan header `X-Branch-ID` dan `Idempotency-Key`, serta deteksi otomatis gangguan jaringan (`isNetworkError`).
- `local_storage/key_value_store.dart` — Abstraksi penyimpanan persisten lokal (`SharedPrefsKeyValueStore` berbasis `shared_preferences` & `InMemoryKeyValueStore` untuk pengujian).
- `auth/auth_controller.dart` & `auth/login_screen.dart` — Manajemen sesi login `/api/v1/auth/login`, pemulihan sesi `/api/v1/auth/me`, perpindahan cabang, dan pemilihan ruang kerja otomatis berdasarkan peran (`mechanic` vs `customer` / `fleet_manager`).
- `offline_queue/mechanic_offline_queue.dart` — Mesin antrean draft offline mekanik dengan `client_draft_uuid` unik yang menyinkronkan kumpulan log ke `POST /api/v1/mechanic-tasks/sync-batch` secara idempoten saat koneksi kembali stabil, serta memblokir keras upaya mutasi stok/keuangan secara offline.
- `features/mechanic/mechanic_home_screen.dart` — Ruang kerja **Aplikasi Mekanik** (antrean WO yang ditugaskan, tombol cepat Mulai/Jeda/Selesai, lembar Checklist Teknis & Pengajuan Temuan Pekerjaan Tambahan dengan nominal terformat Indonesia, lampiran path foto bukti lokal, serta indikator & tombol sinkronisasi draft offline).
- `features/customer_fleet/customer_fleet_home_screen.dart` — Ruang kerja **Portal Pelanggan & PIC Armada** 4 tab:
  1. **Kendaraan**: Daftar unit terdaftar, odometer terkini, & pelacakan status Work Order aktif.
  2. **Booking & DP**: Riwayat jadwal booking, status DP, & formulir pengajuan Booking Baru.
  3. **Estimasi & Tagihan**: Tinjauan versi estimasi (`V1`, `V2`) beserta tombol **Setujui / Tolak Estimasi** dan rincian Invoice, potongan DP, serta Sisa Pembayaran.
  4. **Notifikasi**: Pemberitahuan status servis bengkel.

---

## 2. Perintah Menjalankan & Menguji Aplikasi Mobile

```powershell
cd mobile
flutter pub get
flutter analyze
flutter test
# Menjalankan ke emulator Android (otomatis mengarah ke http://10.0.2.2:8000/api/v1):
flutter run
```
