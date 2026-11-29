# PHASE 5F — RELEASE & ROLLBACK PROCEDURE
## Bengkel Management System (BMS SaaS)

---

## 1. Pemisahan Konfigurasi Lingkungan

- **Development**: `.env` lokal (`APP_ENV=local`, `BMS_VEHICLE_INTEGRATION_DRIVER=mock`, Sandbox WA & Payment Gateway).
- **Staging**: Mengacu [.env.staging.example](file:///c:/laragon/www/bengkl-new/.env.staging.example) (`APP_ENV=staging`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, HTTPS wajib, provider eksternal **tetap Sandbox** — dilarang menjalankan transaksi bayar atau pesan WhatsApp live saat pengujian).
- **Production**: Mengacu [.env.production.example](file:///c:/laragon/www/bengkl-new/.env.production.example) (`APP_ENV=production`, `APP_DEBUG=false`, `LOG_STACK=daily`, `LOG_LEVEL=warning`, kredensial live resmi).

---

## 2. Prosedur Rilis Berulang (Repeatable Release Steps)

1. **Pre-Release Gate**:
   - Pastikan seluruh test lulus (`php artisan test`, `flutter analyze`, `flutter test`, `npm run build`).
   - Pastikan nomor versi rilis (Semantic Versioning, mis. `v1.0.0`) dan `CHANGELOG` telah diperbarui.
   - Uji seluruh migration terlebih dahulu pada lingkungan **Staging** (`php artisan migrate --pretend` lalu `php artisan migrate --force`).
2. **Backup Wajib Sebelum Rilis Berisiko**:
   ```bash
   php artisan pilot:backup --retention-days=30
   ```
3. **Eksekusi Deployment**:
   ```bash
   php artisan down --retry=60
   git fetch --tags && git checkout tags/vX.Y.Z
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   php artisan queue:restart
   php artisan up
   ```
4. **Post-Release Smoke Verification**:
   - Cek `GET /api/v1/health` mengembalikan HTTP `200` (`status: ok`).
   - Cek `/platform/monitoring` tidak menampilkan alert kritis.
   - Verifikasi login web & API serta pencatatan `X-Correlation-ID`.

---

## 3. Prosedur Rollback Aman

1. Aktifkan mode perawatan: `php artisan down --retry=60`.
2. Kembalikan kode aplikasi ke tag rilis stabil sebelumnya (`git checkout tags/vPREV`).
3. Jalankan ulang `composer install --no-dev --optimize-autoloader` dan `php artisan optimize:clear && php artisan config:cache`.
4. Jika migration baru merusak kompatibilitas:
   - Untuk perubahan skema ringan tanpa data baru: `php artisan migrate:rollback --step=1 --force`.
   - Untuk kerusakan data: pulihkan dari arsip backup pre-release menggunakan `php artisan pilot:restore <path> --force`.
5. Restart queue worker (`php artisan queue:restart`), verifikasi `GET /api/v1/health`, lalu jalankan `php artisan up`.
