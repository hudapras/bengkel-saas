# Bengkel Management System (BMS SaaS)

Platform **Multi-Tenant & Multi-Branch SaaS** terintegrasi untuk manajemen operasional bengkel modern (Mobil, Motor, dan Truk). Saat ini **PHASE 1 — FOUNDATION** telah terimplementasi penuh di atas **Laravel 13 (`v13.44.1`)**, **Laravel Sanctum (`v4.5.0`)**, **MySQL 8**, **Tailwind CSS v4**, dan **Alpine.js**.

---

## Status Implementasi Saat Ini

- **PHASE 0 (Project Analysis & Architecture)**: Selesai
- **PHASE 1 (Foundation SaaS, Multi-Tenant, Multi-Branch, RBAC, Master Pelanggan & Kendaraan, Fondasi Integrasi & Langganan, Audit Log, REST API v1)**: **Selesai & Teruji**
- **PHASE 2 s.d. PHASE 6**: Siap dilanjutkan sesuai [DEVELOPMENT_ROADMAP.md](./docs/DEVELOPMENT_ROADMAP.md)

---

## Tech Stack Terpasang

| Layer | Teknologi | Versi Aktual Terpasang |
| :--- | :--- | :--- |
| **Backend & REST API** | Laravel Framework + Laravel Sanctum | Laravel `13.44.1`, Sanctum `4.5.0`, PHP `8.5.11` |
| **Frontend Web** | Laravel Blade + Tailwind CSS + Alpine.js + Vite | Tailwind `4.x`, Alpine `3.x`, Vite `8.4` |
| **Database** | MySQL (InnoDB, UTF8MB4, Foreign Keys) | MySQL `8.0.30` (`bengkel_saas` & `bengkel_saas_test`) |
| **Testing** | PHPUnit Feature & Security Suite | PHPUnit `12.5` (Multi-Tenant Cross-Isolation Suite) |

---

## Panduan Menjalankan Proyek Secara Lokal (Laragon Windows)

1. **Pastikan PHP 8.4+ Laragon berada di urutan pertama PATH terminal**:
   ```powershell
   $env:PATH = "C:\laragon\bin\php\php-8.5.11-Win32-vs17-x64;" + $env:PATH
   ```
2. **Instalasi & Migrasi Database**:
   ```powershell
   composer install
   npm.cmd install
   npm.cmd run build
   php artisan migrate:fresh --seed
   ```
3. **Menjalankan Server Pengembangan**:
   - Melalui Virtual Host Laragon: `http://bengkl-new.test`
   - Atau built-in server: `php artisan serve` (`http://127.0.0.1:8000`)
4. **Menjalankan Automated Tests**:
   ```powershell
   php artisan test
   ```

> **Catatan Keamanan Seeder**: Akun demo pada `DemoDataSeeder` hanya dijalankan pada environment non-production (`local`/`testing`) dan otomatis diblokir apabila `APP_ENV=production`.

---

## Dokumentasi Lengkap (`docs/`)

1. [Laporan Implementasi Phase 1 (`docs/PHASE_1_REPORT.md`)](./docs/PHASE_1_REPORT.md)
2. [Arsitektur Sistem & Isolasi Multi-Tenant (`docs/ARCHITECTURE.md`)](./docs/ARCHITECTURE.md)
3. [Entity Relationship Diagram (`docs/ERD.md`)](./docs/ERD.md)
4. [Spesifikasi Database (`docs/DATABASE.md`)](./docs/DATABASE.md)
5. [Dokumentasi REST API v1 & Kontrak Integrasi (`docs/API.md`)](./docs/API.md)
6. [Roadmap Pengembangan (`docs/DEVELOPMENT_ROADMAP.md`)](./docs/DEVELOPMENT_ROADMAP.md)
7. [Pertanyaan Terbuka (`docs/OPEN_QUESTIONS.md`)](./docs/OPEN_QUESTIONS.md)
8. [Changelog (`docs/CHANGELOG.md`)](./docs/CHANGELOG.md)
