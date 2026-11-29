# PHASE 4 — SECURITY & DATA ISOLATION REVIEW
## Bengkel Management System (BMS SaaS)

---

## 1. Isolasi Multi-Tenant & Multi-Cabang pada Seluruh Fitur Phase 4

1. **Tenant Isolation (`BelongsToTenant` + Validasi Konteks)**:
   - Seluruh tabel baru Phase 4 (`fleet_divisions`, `fleet_vehicle_placement_histories`, `fleet_approval_tiers`, `estimate_tier_approvals`, `service_reminders`, `tenant_warranty_settings`, `service_warranties`, `warranty_claims`, `tenant_whatsapp_settings`, `whatsapp_templates`, `whatsapp_outbound_messages`, `whatsapp_webhook_logs`) mengikat `tenant_id` secara eksplisit.
   - Ekspor laporan `.xlsx` & `.pdf` diverifikasi melalui pengujian otomatis lintas-tenant (`Tenant A` vs `Tenant B`) untuk memastikan tidak ada kebocoran SKU, pendapatan, ataupun piutang antar-bengkel.
2. **Branch & Fleet Division Isolation**:
   - Staf non-Owner dibatasi hanya pada cabang yang ditugaskan (`resolveAllowedBranchIds`, `canAccessBranch`).
   - Akun PIC/Viewer/Driver Armada yang ditempatkan pada `fleet_division_id` tertentu diblokir (`403 Forbidden`) apabila mencoba menyetujui estimasi atau mengunduh laporan biaya pada divisi lain dalam perusahaan yang sama.

---

## 2. Keamanan Kredensial Integrasi, Webhook, & File Lampiran

1. **Perlindungan Rahasia WhatsApp & Payment Gateway**:
   - `TenantWhatsAppSetting` mengenkripsi `api_token` dan `webhook_secret` di database (`encrypted` cast) serta menyembunyikannya melalui `$hidden = ['api_token', 'webhook_secret']`.
   - `TenantDpSetting` menyembunyikan `webhook_secret`.
   - Aplikasi Flutter (`mobile/lib/`) **sama sekali tidak menyimpan secret key** WhatsApp maupun Payment Gateway; seluruh pembuatan sesi pembayaran dan pengiriman pesan dilakukan oleh server Laravel melalui Bearer Token Sanctum.
2. **Verifikasi Signature HMAC-SHA256 & Sanitasi Log Webhook**:
   - Endpoint publik `/api/v1/webhooks/whatsapp/{provider}` dan `/api/v1/webhooks/payment-gateway/sandbox` menggunakan `hash_equals(hash_hmac('sha256', ...))` (tahan timing attack), menolak signature tidak valid dengan HTTP `401`, dan menyensor kunci sensitif (`***REDACTED***`) sebelum menyimpan payload audit.
3. **Immutability Audit Finansial & Persetujuan**:
   - `EstimateApproval`, `EstimateTierApproval`, dan `FleetVehiclePlacementHistory` memblokir mutasi `updating` dan `deleting` pada level model untuk menjaga integritas bukti audit.
   - Foto item QC dan dokumen surat jalan GRN disimpan melalui `TenantStorageService` dengan pemeriksaan ACL per peran dan tenant.
