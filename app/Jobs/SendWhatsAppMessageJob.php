<?php

namespace App\Jobs;

use App\Services\Notification\WhatsAppIntegrationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWhatsAppMessageJob implements ShouldQueue
{
    use Queueable;

    /**
     * Jumlah maksimum percobaan pada level worker queue (selaras dengan max_attempts pesan).
     */
    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 15, 45];

    public function __construct(
        public readonly int $outboundMessageId,
    ) {}

    public function handle(WhatsAppIntegrationService $whatsAppService): void
    {
        $whatsAppService->attemptDelivery($this->outboundMessageId);
    }
}
