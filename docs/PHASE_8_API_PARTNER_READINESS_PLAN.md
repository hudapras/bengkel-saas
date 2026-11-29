# PHASE 8D — PRODUCT API & PARTNER READINESS PLAN
## Bengkel Management System (BMS SaaS)

**Keputusan Saat Ini**: API eksternal publik untuk mitra pihak ketiga **BELUM DIBUKA** sebelum ada permintaan mitra nyata, security review independen, dan portal dokumentasi OpenAPI siap.

---

## Rancangan Arsitektur Partner API (Bila Disetujui Pemilik Produk)

1. **Versioning & Deprecation**: Prefix `/api/v1/*` (breaking change wajib `/api/v2/*`), masa tenggang deprecation minimal **90 hari** dengan header `Deprecation` & `Sunset`.
2. **Authentication & Tenant Scoping**:
   - OAuth2 Client Credentials atau Scoped API Key yang **terikat keras ke 1 `tenant_id`** + daftar `scopes` eksplisit (mis. `invoices:read`, `vehicles:read`, `work_orders:read`) — mustahil mengakses data tenant lain atau melewati RBAC cabang.
3. **Rate Limiting & Usage Monitoring**:
   - Kuota per menit & per hari berdasarkan paket langganan, dilengkapi header `X-RateLimit-Remaining` dan metrik pemakaian per partner key.
4. **Outbound Webhook Subscriptions**:
   - Partner dapat mendaftarkan URL HTTPS webhook untuk event terpilih (`work_order.completed`, `invoice.issued`, `payment.succeeded`).
   - Penandatanganan wajib `HMAC-SHA256` (`X-BMS-Signature`) + `X-Webhook-Timestamp` (anti-replay ±300 detik) + `idempotency_key` + exponential backoff retry + dead-letter delivery log.
5. **Sandbox Environment**:
   - Lingkungan `staging/sandbox` terpisah dengan data uji sintetis dan provider pembayaran/WA sandbox agar mitra dapat menguji tanpa menyentuh data produksi.
