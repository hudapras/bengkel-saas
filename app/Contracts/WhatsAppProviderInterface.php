<?php

namespace App\Contracts;

use App\Models\WhatsAppOutboundMessage;

interface WhatsAppProviderInterface
{
    public function providerName(): string;

    /**
     * Mengirim pesan template WhatsApp ke provider eksternal / sandbox.
     *
     * @param  array<string, mixed>  $config
     * @return array{accepted: bool, provider_message_id: ?string, error: ?string}
     */
    public function sendTemplateMessage(WhatsAppOutboundMessage $message, array $config = []): array;

    /**
     * Memverifikasi signature HMAC-SHA256 webhook dari provider tanpa membocorkan secret.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     */
    public function verifyWebhookSignature(string $rawPayload, array $headers, array $config = []): bool;
}
