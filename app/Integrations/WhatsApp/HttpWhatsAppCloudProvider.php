<?php

namespace App\Integrations\WhatsApp;

use App\Contracts\WhatsAppProviderInterface;
use App\Models\WhatsAppOutboundMessage;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Adapter HTTP generik untuk WhatsApp Cloud API / BSP resmi.
 * Seluruh kredensial hanya dibaca dari backend (terenkripsi di database) dan tidak pernah dikirim ke klien.
 */
class HttpWhatsAppCloudProvider implements WhatsAppProviderInterface
{
    public function providerName(): string
    {
        return 'whatsapp_cloud';
    }

    public function sendTemplateMessage(WhatsAppOutboundMessage $message, array $config = []): array
    {
        $endpoint = trim((string) ($config['api_endpoint'] ?? ''));
        $token = trim((string) ($config['api_token'] ?? ''));

        if ($endpoint === '' || $token === '') {
            return [
                'accepted' => false,
                'provider_message_id' => null,
                'error' => 'Konfigurasi endpoint atau token WhatsApp Cloud API belum lengkap di server.',
            ];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(10)
                ->acceptJson()
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'to' => $message->recipient_phone,
                    'type' => 'template',
                    'template' => [
                        'name' => $message->template_code,
                        'language' => ['code' => $message->payload_snapshot['language_code'] ?? 'id'],
                        'body_preview' => $message->payload_snapshot['rendered_body'] ?? '',
                    ],
                ]);

            if (! $response->successful()) {
                return [
                    'accepted' => false,
                    'provider_message_id' => null,
                    'error' => 'HTTP '.$response->status().' dari provider WhatsApp.',
                ];
            }

            $msgId = (string) ($response->json('messages.0.id') ?? $response->json('message_id') ?? '');
            if ($msgId === '') {
                return [
                    'accepted' => false,
                    'provider_message_id' => null,
                    'error' => 'Provider tidak mengembalikan provider_message_id yang sah.',
                ];
            }

            return [
                'accepted' => true,
                'provider_message_id' => $msgId,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'accepted' => false,
                'provider_message_id' => null,
                'error' => 'Gangguan jaringan ke provider WhatsApp: '.$e->getMessage(),
            ];
        }
    }

    public function verifyWebhookSignature(string $rawPayload, array $headers, array $config = []): bool
    {
        $secret = trim((string) ($config['webhook_secret'] ?? ''));
        if ($secret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);
        $provided = (string) (
            $headers['x-hub-signature-256']
            ?? $headers['X-Hub-Signature-256']
            ?? $headers['x-whatsapp-signature']
            ?? $headers['X-WhatsApp-Signature']
            ?? ''
        );

        if (str_starts_with($provided, 'sha256=')) {
            $provided = substr($provided, 7);
        }

        return $provided !== '' && hash_equals($expected, $provided);
    }
}
