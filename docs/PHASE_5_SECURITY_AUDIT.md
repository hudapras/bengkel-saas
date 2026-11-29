# PHASE 5B — SECURITY AUDIT & HARDENING REPORT
## Bengkel Management System (BMS SaaS)

**Catatan Kepatuhan**: Dokumen ini merangkum hasil audit teknis dan perbaikan pengamanan aplikasi secara terverifikasi. Sistem **tidak mengklaim** sertifikasi keamanan formal (seperti ISO 27001, SOC 2, atau PCI-DSS) maupun asesmen kepatuhan hukum formal tanpa audit pihak ketiga yang berwenang.

---

## 1. Matriks Audit & Perbaikan Security Hardening

| Domain Keamanan | Mekanisme & Perbaikan yang Diterapkan | Status Verifikasi |
|---|---|---|
| **Autentikasi, Session, Token, & Logout** | `SESSION_DRIVER=database`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_SERIALIZATION=json`; `config/sanctum.php` menetapkan `expiration = 1440 menit` (dapat dikonfigurasi via `SANCTUM_TOKEN_EXPIRATION_MINUTES`); endpoint `POST /api/v1/auth/logout-all` mencabut seluruh token perangkat aktif; reset password otomatis memanggil `$user->tokens()->delete()`. | **VERIFIED** |
| **HTTP Security Headers** | [SecurityHeadersMiddleware.php](file:///c:/laragon/www/bengkl-new/app/Http/Middleware/SecurityHeadersMiddleware.php) menyuntikkan `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, dan `Strict-Transport-Security` (HSTS) pada koneksi HTTPS/production. | **VERIFIED** |
| **Authorization (Tenant, Branch, Role, & Fleet Division)** | `ResolveTenantContext` berjalan sebelum `SubstituteBindings` (fail-closed); `BelongsToTenant` + Policy + `TenantStorageService` ACL memverifikasi kepemilikan di sisi server pada seluruh endpoint dan ekspor `.xlsx`/`.pdf`/`.csv`. | **VERIFIED** |
| **Proteksi SQLi, XSS, CSRF, & IDOR** | Seluruh query menggunakan Eloquent / parameterized bindings; Blade auto-escaping (`{{ }}`); CSRF token wajib pada seluruh rute web mutasi; Route Model Binding tunduk pada `TenantScope` dan Policy untuk mencegah IDOR lintas tenant/cabang. | **VERIFIED** |
| **Rate Limiting Sensitif** | Limiter khusus: `login` (`8/menit`), `otp-approval` (`10/menit`), `password-reset` (`5/menit`), `webhooks` (`60/menit`), dan `api` (`120/menit`). | **VERIFIED** |
| **Signature Webhook & Anti-Replay** | Verifikasi `hash_equals(hash_hmac('sha256', ...))` pada Payment Gateway & WhatsApp webhook + validasi timestamp window (`X-Webhook-Timestamp` toleransi ±300 detik) untuk memblokir replay payload kadaluwarsa (`401`), ditambah deduplikasi idempoten berbasis `webhook_event_id`. | **VERIFIED** |
| **Pengelolaan Secret & OAuth2** | `api_token` & `webhook_secret` terenkripsi & `$hidden` di backend (nol secret di Flutter); `HttpVehicleApiClient` mengimplementasikan OAuth2 `client_credentials` token exchange + caching aman di server. | **VERIFIED** |
| **File Privat Antar-Tenant** | Berkas disimpan pada disk privat non-publik dan disajikan hanya melalui `TenantStorageService::streamTenantFile` dengan pengecekan tenant & peran. | **VERIFIED** |
| **Tautan Persetujuan & OTP** | Token SHA-256 64-karakter, OTP ter-hash `bcrypt`, batas 5 percobaan (lockout permanen), masa berlaku terbatas, dan otomatis dicabut saat revisi estimasi baru terbit. | **VERIFIED** |
| **Audit Log & Kebijakan Data Pribadi (PII)** | Tindakan kritis dicatat ke `audit_logs`; opt-out komunikasi (`communication_opt_in = false`) dihormati di reminder & WhatsApp; retensi log webhook menyensor field rahasia (`***REDACTED***`). Kebijakan penyimpanan/penghapusan data pribadi: data transaksi akuntansi/invoice/WO dipertahankan sesuai kebutuhan pembukuan bengkel, sementara akun pengguna nonaktif dapat dinonaktifkan (`status = inactive`) dan nomor kontak/email pelanggan dapat dianonimisasi melalui prosedur koreksi data ber-audit trail atas permintaan resmi pemilik data. | **VERIFIED** |
