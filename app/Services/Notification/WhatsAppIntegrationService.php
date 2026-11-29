<?php

namespace App\Services\Notification;

use App\Contracts\WhatsAppProviderInterface;
use App\Integrations\WhatsApp\HttpWhatsAppCloudProvider;
use App\Integrations\WhatsApp\SandboxWhatsAppProvider;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Customer;
use App\Models\TenantWhatsAppSetting;
use App\Models\User;
use App\Models\WhatsAppOutboundMessage;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppWebhookLog;
use App\Models\WorkshopNotification;
use App\Services\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WhatsAppIntegrationService
{
    public const SUPPORTED_EVENTS = [
        'booking_confirmed' => 'Konfirmasi Booking Servis',
        'booking_reminder' => 'Pengingat Jadwal Booking',
        'dp_verified' => 'Pembayaran DP Berhasil',
        'estimate_sent' => 'Pengiriman Estimasi & Tautan Persetujuan',
        'additional_work_requested' => 'Permintaan Persetujuan Pekerjaan Tambahan',
        'ready_for_pickup' => 'Kendaraan Lulus QC & Siap Diambil',
        'invoice_issued' => 'Penerbitan Invoice & Tagihan',
        'service_reminder' => 'Pengingat Servis Berkala',
    ];

    private const STATUS_RANK = [
        'queued' => 1,
        'failed' => 1,
        'sent' => 2,
        'delivered' => 3,
        'read' => 4,
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getOrCreateSettings(?int $tenantId = null): TenantWhatsAppSetting
    {
        $resolvedTenantId = $tenantId ?? (int) $this->tenantContext->tenantId();

        $settings = TenantWhatsAppSetting::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $resolvedTenantId],
            [
                'provider' => 'sandbox',
                'is_enabled' => false,
                'is_production_approved' => false,
                'default_max_attempts' => 3,
                'webhook_secret' => 'sandbox-whatsapp-webhook-secret',
            ]
        );

        $this->ensureDefaultTemplates($resolvedTenantId);

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(User $actor, array $data): TenantWhatsAppSetting
    {
        if (! $actor->isOwner() && ! $actor->hasRole('manager')) {
            throw new AuthorizationException('Hanya Pemilik Bengkel atau Manager yang dapat mengubah konfigurasi WhatsApp Business API.');
        }

        return DB::transaction(function () use ($actor, $data): TenantWhatsAppSetting {
            $settings = $this->getOrCreateSettings($actor->tenant_id);

            $updates = [
                'provider' => $data['provider'] ?? $settings->provider,
                'is_enabled' => array_key_exists('is_enabled', $data) ? (bool) $data['is_enabled'] : $settings->is_enabled,
                'is_production_approved' => array_key_exists('is_production_approved', $data) ? (bool) $data['is_production_approved'] : $settings->is_production_approved,
                'sender_phone_number' => array_key_exists('sender_phone_number', $data) ? $data['sender_phone_number'] : $settings->sender_phone_number,
                'api_endpoint' => array_key_exists('api_endpoint', $data) ? $data['api_endpoint'] : $settings->api_endpoint,
                'default_max_attempts' => isset($data['default_max_attempts']) ? max(1, min(5, (int) $data['default_max_attempts'])) : $settings->default_max_attempts,
                'updated_by' => $actor->id,
            ];

            if (! empty($data['api_token'])) {
                $updates['api_token'] = trim((string) $data['api_token']);
            }
            if (! empty($data['webhook_secret'])) {
                $updates['webhook_secret'] = trim((string) $data['webhook_secret']);
            }

            $settings->update($updates);

            $this->auditLogger->log(
                action: 'whatsapp.settings_updated',
                module: 'notifications',
                entity: $settings,
                newValues: [
                    'provider' => $settings->provider,
                    'is_enabled' => $settings->is_enabled,
                    'is_production_approved' => $settings->is_production_approved,
                    'default_max_attempts' => $settings->default_max_attempts,
                    'api_token_configured' => ! empty($settings->api_token),
                ],
            );

            return $settings->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertTemplate(User $actor, array $data): WhatsAppTemplate
    {
        if (! $actor->isOwner() && ! $actor->hasRole('manager') && ! $actor->hasPermissionTo('notifications.manage')) {
            throw new AuthorizationException('Anda tidak berwenang mengelola template WhatsApp.');
        }

        $tpl = WhatsAppTemplate::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $actor->tenant_id,
                'template_code' => strtolower(trim((string) $data['template_code'])),
            ],
            [
                'event_type' => (string) $data['event_type'],
                'language_code' => (string) ($data['language_code'] ?? 'id'),
                'body_template' => trim((string) $data['body_template']),
                'approval_status' => (string) ($data['approval_status'] ?? 'approved'),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]
        );

        return $tpl;
    }

    /**
     * Mengantrekan pengiriman pesan WhatsApp melalui Queue dengan Idempotency-Key & pemeriksaan Consent.
     * ATURAN KETAT: Pesan berstatus awal 'queued' — TIDAK PERNAH diklaim 'sent' sebelum konfirmasi provider!
     *
     * @param  array<string, mixed>  $data
     */
    public function enqueueOutboundMessage(array $data, bool $dispatchToQueue = true): WhatsAppOutboundMessage
    {
        $tenantId = (int) ($data['tenant_id'] ?? $this->tenantContext->tenantId());
        $settings = $this->getOrCreateSettings($tenantId);

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Idempotency-Key wajib disertakan untuk mencegah pengiriman pesan WhatsApp ganda.'],
            ]);
        }

        $existing = WhatsAppOutboundMessage::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        $customerId = ! empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        if ($customerId !== null) {
            $customer = Customer::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($customerId);
            if ($customer && $customer->communication_opt_in === false) {
                throw ValidationException::withMessages([
                    'consent' => ['Pelanggan telah memilih berhenti menerima pesan otomatis (opt-out komunikasi).'],
                ]);
            }
        }

        $normalizedPhone = $this->normalizePhone((string) ($data['recipient_phone'] ?? ''));
        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'recipient_phone' => ['Nomor WhatsApp penerima tidak valid.'],
            ]);
        }

        $eventType = (string) $data['event_type'];
        $templateCode = ! empty($data['template_code'])
            ? strtolower(trim((string) $data['template_code']))
            : 'bms_'.$eventType.'_id';

        $outbound = DB::transaction(function () use ($tenantId, $settings, $data, $customerId, $normalizedPhone, $eventType, $templateCode, $idempotencyKey): WhatsAppOutboundMessage {
            return WhatsAppOutboundMessage::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'] ?? null,
                'customer_id' => $customerId,
                'notification_id' => $data['notification_id'] ?? null,
                'event_type' => $eventType,
                'template_code' => $templateCode,
                'recipient_phone' => $normalizedPhone,
                'idempotency_key' => $idempotencyKey,
                'provider' => $settings->provider,
                'payload_snapshot' => [
                    'rendered_body' => (string) ($data['rendered_body'] ?? ''),
                    'language_code' => 'id',
                    'production_approved' => (bool) $settings->is_production_approved,
                    'simulate_provider_failure' => (bool) ($data['simulate_provider_failure'] ?? false),
                ],
                'status' => 'queued',
                'attempts' => 0,
                'max_attempts' => max(1, (int) ($data['max_attempts'] ?? $settings->default_max_attempts ?? 3)),
                'queued_at' => now(),
            ]);
        });

        if ($dispatchToQueue) {
            SendWhatsAppMessageJob::dispatch($outbound->id);
        }

        return $outbound->fresh();
    }

    /**
     * Eksekusi pengiriman terkendali oleh Worker Queue dengan batas percobaan (bounded retry) & validasi status template.
     */
    public function attemptDelivery(int $outboundMessageId): WhatsAppOutboundMessage
    {
        return DB::transaction(function () use ($outboundMessageId): WhatsAppOutboundMessage {
            $msg = WhatsAppOutboundMessage::withoutGlobalScopes()->lockForUpdate()->findOrFail($outboundMessageId);

            if (in_array($msg->status, ['sent', 'delivered', 'read'], true)) {
                return $msg;
            }

            if ($msg->attempts >= $msg->max_attempts) {
                $msg->update([
                    'status' => 'failed',
                    'failed_at' => $msg->failed_at ?? now(),
                    'last_error' => $msg->last_error ?: 'Melampaui batas maksimum percobaan pengiriman.',
                ]);

                return $msg->fresh();
            }

            if ($msg->customer_id) {
                $cust = Customer::withoutGlobalScopes()->find($msg->customer_id);
                if ($cust && $cust->communication_opt_in === false) {
                    $msg->update([
                        'status' => 'failed',
                        'failed_at' => now(),
                        'last_error' => 'Pengiriman dibatalkan karena pelanggan telah melakukan opt-out komunikasi.',
                    ]);

                    return $msg->fresh();
                }
            }

            // Validasi template: tangani template belum tersedia (unavailable) atau ditolak (rejected) tanpa infinite loop!
            $template = WhatsAppTemplate::withoutGlobalScopes()
                ->where('tenant_id', $msg->tenant_id)
                ->where('template_code', $msg->template_code)
                ->first();

            if (! $template || ! $template->is_active || in_array($template->approval_status, ['rejected', 'unavailable'], true)) {
                $reason = ! $template
                    ? "Template WhatsApp '{$msg->template_code}' belum tersedia pada bengkel ini."
                    : "Template WhatsApp '{$msg->template_code}' berstatus {$template->approval_status} / nonaktif sehingga tidak dapat dikirim.";

                $msg->update([
                    'attempts' => $msg->attempts + 1,
                    'status' => 'failed',
                    'failed_at' => now(),
                    'last_error' => $reason,
                ]);

                return $msg->fresh();
            }

            $settings = $this->getOrCreateSettings($msg->tenant_id);
            $provider = $this->resolveProvider($settings->provider);

            $newAttempts = $msg->attempts + 1;
            $result = $provider->sendTemplateMessage($msg, [
                'api_endpoint' => $settings->api_endpoint,
                'api_token' => $settings->api_token,
            ]);

            if ($result['accepted'] === true && ! empty($result['provider_message_id'])) {
                $msg->update([
                    'provider' => $provider->providerName(),
                    'provider_message_id' => $result['provider_message_id'],
                    'attempts' => $newAttempts,
                    'status' => 'sent',
                    'sent_at' => now(),
                    'last_error' => null,
                ]);

                if ($msg->notification_id) {
                    WorkshopNotification::withoutGlobalScopes()
                        ->whereKey($msg->notification_id)
                        ->update([
                            'status' => 'sent',
                            'sent_at' => now(),
                        ]);
                }
            } else {
                $reachedMax = $newAttempts >= $msg->max_attempts;
                $msg->update([
                    'provider' => $provider->providerName(),
                    'attempts' => $newAttempts,
                    'status' => $reachedMax ? 'failed' : 'queued',
                    'failed_at' => $reachedMax ? now() : null,
                    'last_error' => $result['error'] ?? 'Provider belum mengonfirmasi pengiriman pesan.',
                ]);
            }

            return $msg->fresh();
        });
    }

    /**
     * Retry terkendali manual/terjadwal untuk pesan yang masih bisa dicoba ulang tanpa melampaui batas wajar.
     */
    public function retryFailedMessage(User $actor, WhatsAppOutboundMessage $message): WhatsAppOutboundMessage
    {
        if ((int) $actor->tenant_id !== (int) $message->tenant_id || ! $actor->hasPermissionTo('notifications.manage')) {
            throw new AuthorizationException('Anda tidak memiliki izin mencoba ulang pengiriman WhatsApp.');
        }

        if (in_array($message->status, ['sent', 'delivered', 'read'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Pesan WhatsApp sudah terkirim dan tidak perlu diulang.'],
            ]);
        }

        $message->update([
            'status' => 'queued',
            'attempts' => 0,
            'failed_at' => null,
        ]);

        return $this->attemptDelivery($message->id);
    }

    /**
     * Memproses webhook status pesan & balasan opt-out (STOP / BERHENTI) dari provider WhatsApp.
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    public function handleWebhook(string $providerKey, string $rawPayload, array $headers): array
    {
        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'payload' => ['Format JSON webhook WhatsApp tidak valid.'],
            ]);
        }

        $eventId = (string) ($decoded['event_id'] ?? '');
        $providerMsgId = (string) ($decoded['provider_message_id'] ?? '');
        $tenantId = isset($decoded['tenant_id']) ? (int) $decoded['tenant_id'] : null;

        $outbound = $providerMsgId !== ''
            ? WhatsAppOutboundMessage::withoutGlobalScopes()->where('provider_message_id', $providerMsgId)->first()
            : null;

        if ($outbound) {
            $tenantId = $outbound->tenant_id;
        }

        $secret = 'sandbox-whatsapp-webhook-secret';
        if ($tenantId) {
            $setting = TenantWhatsAppSetting::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
            if ($setting && ! empty($setting->webhook_secret)) {
                $secret = $setting->webhook_secret;
            }
        }

        $provider = $this->resolveProvider($providerKey);
        $safeHeaders = [
            'user-agent' => $headers['user-agent'] ?? $headers['User-Agent'] ?? null,
            'signature_present' => ! empty($headers['x-whatsapp-signature'] ?? $headers['X-WhatsApp-Signature'] ?? $headers['x-hub-signature-256'] ?? ''),
        ];
        $maskedPayload = $this->maskSensitivePayload($decoded);

        if (! $provider->verifyWebhookSignature($rawPayload, $headers, ['webhook_secret' => $secret])) {
            WhatsAppWebhookLog::query()->create([
                'tenant_id' => $tenantId,
                'provider' => $provider->providerName(),
                'webhook_event_id' => $eventId ?: null,
                'provider_message_id' => $providerMsgId ?: null,
                'signature_valid' => false,
                'processing_status' => 'rejected_signature',
                'headers_snapshot' => $safeHeaders,
                'payload' => $maskedPayload,
                'notes' => 'Signature HMAC-SHA256 webhook WhatsApp tidak cocok.',
                'received_at' => now(),
            ]);

            abort(401, 'Signature webhook WhatsApp tidak sah.');
        }

        return DB::transaction(function () use ($provider, $tenantId, $outbound, $eventId, $providerMsgId, $decoded, $safeHeaders, $maskedPayload): array {
            if ($eventId !== '') {
                $duplicate = WhatsAppWebhookLog::query()
                    ->where('provider', $provider->providerName())
                    ->where('webhook_event_id', $eventId)
                    ->where('processing_status', 'processed')
                    ->lockForUpdate()
                    ->exists();

                if ($duplicate) {
                    WhatsAppWebhookLog::query()->create([
                        'tenant_id' => $tenantId,
                        'provider' => $provider->providerName(),
                        'webhook_event_id' => $eventId,
                        'provider_message_id' => $providerMsgId ?: null,
                        'signature_valid' => true,
                        'processing_status' => 'duplicate_ignored',
                        'headers_snapshot' => $safeHeaders,
                        'payload' => $maskedPayload,
                        'notes' => 'Event webhook WhatsApp duplikat diabaikan secara idempoten.',
                        'received_at' => now(),
                    ]);

                    return [
                        'duplicate' => true,
                        'status' => $outbound?->fresh()?->status,
                    ];
                }
            }

            // 1. Tangani balasan Opt-Out pelanggan (STOP / BERHENTI / UNSUBSCRIBE)
            $inboundText = strtoupper(trim((string) ($decoded['inbound_text'] ?? '')));
            $fromPhone = $this->normalizePhone((string) ($decoded['from_phone'] ?? ''));
            $optedOut = false;

            if ($tenantId && $fromPhone && in_array($inboundText, ['STOP', 'BERHENTI', 'UNSUBSCRIBE'], true)) {
                $localSuffix = substr($fromPhone, 2);
                $customers = Customer::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where(function ($q) use ($fromPhone, $localSuffix): void {
                        $q->where('phone', $fromPhone)
                            ->orWhere('phone', '0'.$localSuffix)
                            ->orWhere('phone', '+'.$fromPhone);
                    })
                    ->get();

                foreach ($customers as $cust) {
                    $cust->update([
                        'communication_opt_in' => false,
                        'communication_opted_out_at' => now(),
                    ]);
                    $optedOut = true;
                }
            }

            // 2. Tangani perubahan status pengiriman (sent -> delivered -> read / failed)
            $newStatus = strtolower(trim((string) ($decoded['status'] ?? '')));
            if ($outbound && in_array($newStatus, ['sent', 'delivered', 'read', 'failed'], true)) {
                $lockedMsg = WhatsAppOutboundMessage::withoutGlobalScopes()->lockForUpdate()->findOrFail($outbound->id);
                $currRank = self::STATUS_RANK[$lockedMsg->status] ?? 0;
                $nextRank = self::STATUS_RANK[$newStatus] ?? 0;

                if ($newStatus === 'failed' && $lockedMsg->status === 'queued') {
                    $lockedMsg->update([
                        'status' => 'failed',
                        'failed_at' => now(),
                        'last_error' => (string) ($decoded['error_message'] ?? 'Dilaporkan gagal oleh webhook provider.'),
                    ]);
                } elseif ($nextRank >= $currRank) {
                    $updates = ['status' => $newStatus];
                    if ($newStatus === 'sent' && ! $lockedMsg->sent_at) {
                        $updates['sent_at'] = now();
                    } elseif ($newStatus === 'delivered') {
                        $updates['sent_at'] = $lockedMsg->sent_at ?? now();
                        $updates['delivered_at'] = $lockedMsg->delivered_at ?? now();
                    } elseif ($newStatus === 'read') {
                        $updates['sent_at'] = $lockedMsg->sent_at ?? now();
                        $updates['delivered_at'] = $lockedMsg->delivered_at ?? now();
                        $updates['read_at'] = $lockedMsg->read_at ?? now();
                    }
                    $lockedMsg->update($updates);
                }

                $outbound = $lockedMsg->fresh();
            }

            WhatsAppWebhookLog::query()->create([
                'tenant_id' => $tenantId,
                'provider' => $provider->providerName(),
                'webhook_event_id' => $eventId ?: null,
                'provider_message_id' => $providerMsgId ?: null,
                'signature_valid' => true,
                'processing_status' => 'processed',
                'headers_snapshot' => $safeHeaders,
                'payload' => $maskedPayload,
                'notes' => $optedOut ? 'Opt-out komunikasi pelanggan berhasil diproses.' : "Webhook status '{$newStatus}' diproses.",
                'received_at' => now(),
            ]);

            return [
                'duplicate' => false,
                'opted_out' => $optedOut,
                'message_status' => $outbound?->status,
            ];
        });
    }

    public function resolveProvider(string $providerKey): WhatsAppProviderInterface
    {
        return match ($providerKey) {
            'whatsapp_cloud', 'cloud' => app(HttpWhatsAppCloudProvider::class),
            default => app(SandboxWhatsAppProvider::class),
        };
    }

    public function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 8) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    private function ensureDefaultTemplates(int $tenantId): void
    {
        if (WhatsAppTemplate::withoutGlobalScopes()->where('tenant_id', $tenantId)->exists()) {
            return;
        }

        foreach (self::SUPPORTED_EVENTS as $eventCode => $label) {
            WhatsAppTemplate::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'template_code' => 'bms_'.$eventCode.'_id',
                'event_type' => $eventCode,
                'language_code' => 'id',
                'body_template' => "[{$label}] {{body}}",
                'approval_status' => 'approved',
                'is_active' => true,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function maskSensitivePayload(array $payload): array
    {
        $masked = [];
        foreach ($payload as $key => $val) {
            if (is_string($key) && preg_match('/(secret|token|password|authorization|api_key)/i', $key)) {
                $masked[$key] = '***REDACTED***';
            } elseif (is_array($val)) {
                $masked[$key] = $this->maskSensitivePayload($val);
            } else {
                $masked[$key] = $val;
            }
        }

        return $masked;
    }
}
