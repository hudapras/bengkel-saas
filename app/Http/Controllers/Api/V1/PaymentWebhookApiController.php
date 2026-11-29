<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Payment;
use App\Services\Billing\InvoiceService;
use App\Services\Booking\BookingDpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookApiController extends ApiController
{
    public function __construct(
        private readonly BookingDpService $dpService,
        private readonly InvoiceService $invoiceService,
    ) {}

    public function handleSandbox(Request $request): JsonResponse
    {
        $rawContent = $request->getContent();
        $headers = [
            'X-Sandbox-Signature' => $request->header('X-Sandbox-Signature', ''),
            'X-Webhook-Timestamp' => $request->header('X-Webhook-Timestamp', ''),
            'User-Agent' => $request->userAgent(),
        ];

        $decoded = json_decode($rawContent, true);
        $providerTxId = is_array($decoded) ? (string) ($decoded['provider_transaction_id'] ?? '') : '';

        $isInvoicePayment = $providerTxId !== '' && (
            str_starts_with($providerTxId, 'SBX-INV-')
            || Payment::withoutGlobalScopes()->where('provider_transaction_id', $providerTxId)->exists()
        );

        $result = $isInvoicePayment
            ? $this->invoiceService->handleSandboxWebhook($rawContent, $headers)
            : $this->dpService->handleSandboxWebhook($rawContent, $headers);

        return $this->success($result, 'Webhook payment gateway berhasil diterima.');
    }
}
