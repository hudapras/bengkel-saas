<?php

namespace App\Integrations\WhatsApp;

use App\Contracts\WhatsAppProviderInterface;
use App\Models\WhatsAppOutboundMessage;
use Illuminate\Support\Str;

/**
 * Sandbox/Mock WhatsApp Business Provider untuk pengembangan, staging, dan CI
 * tanpa mengklaim persetujuan produksi akun WhatsApp Business yang belum tersedia.
 */
class SandboxWhatsAppProvider implements WhatsAppProviderInterface
{
    public function providerName(): string
    {
        return 'sandbox';
    }

    public function sendTemplateMessage(WhatsAppOutboundMessage $message, array $config = []): array
    {
        $payload = $message->payload_snapshot ?? [];

        if (! empty($payload['simulate_provider_failure']) || ! empty($config['simulate_failure'])) {
            return [
                'accepted' => false,
                'provider_message_id' => null,
                'error' => 'Simulated Sandbox WhatsApp provider timeout / gateway error.',
            ];
        }

        return [
            'accepted' => true,
            'provider_message_id' => 'wamid.SBX.'.strtoupper(Str::random(14)),
            'error' => null,
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, array $headers, array $config = []): bool
    {
        $tsHeader = $headers['x-webhook-timestamp'] ?? $headers['X-Webhook-Timestamp'] ?? null;
        if ($tsHeader !== null && trim((string) $tsHeader) !== '') {
            $ts = is_numeric($tsHeader) ? (int) $tsHeader : strtotime((string) $tsHeader);
            if ($ts === false || abs(time() - $ts) > 300) {
                return false;
            }
        }

        $secret = (string) ($config['webhook_secret'] ?? 'sandbox-whatsapp-webhook-secret');
        $expected = hash_hmac('sha256', $rawPayload, $secret);
        $provided = (string) (
            $headers['x-whatsapp-signature']
            ?? $headers['X-WhatsApp-Signature']
            ?? $headers['x-hub-signature-256']
            ?? $headers['X-Hub-Signature-256']
            ?? ''
        );

        if (str_starts_with($provided, 'sha256=')) {
            $provided = substr($provided, 7);
        }

        return $provided !== '' && hash_equals($expected, $provided);
    }
}
