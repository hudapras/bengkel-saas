<?php

namespace App\Integrations\Payment;

use App\Contracts\PaymentGatewayInterface;
use App\Models\BookingPayment;
use App\Models\Payment;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Konektor tunggal Sandbox Payment Gateway untuk DP Booking & Pembayaran Online Invoice (Phase 4F)
 * dengan arsitektur Direct Merchant Settlement ke akun bengkel tanpa mencampur biaya langganan SaaS.
 */
class SandboxPaymentGatewayProvider implements PaymentGatewayInterface
{
    public function providerName(): string
    {
        return 'sandbox_gateway';
    }

    public function createPaymentSession(BookingPayment|Payment $payment, array $config = []): array
    {
        if (! empty($config['simulate_network_error'])) {
            throw new RuntimeException('Koneksi jaringan ke Payment Gateway gagal / timeout.');
        }

        $prefix = $payment instanceof Payment ? 'SBX-INV-' : 'SBX-TX-';
        $txId = $prefix.strtoupper(Str::random(10));

        return [
            'provider_transaction_id' => $txId,
            'payment_reference' => $payment->payment_number,
            'checkout_url' => url('/sandbox-checkout/'.$txId),
            'expires_at' => now()->addMinutes(60)->toIso8601String(),
            'settlement_mode' => 'direct_tenant_merchant',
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

        $secret = (string) ($config['webhook_secret'] ?? 'sandbox-webhook-secret');
        $expected = hash_hmac('sha256', $rawPayload, $secret);
        $provided = (string) ($headers['x-sandbox-signature'] ?? $headers['X-Sandbox-Signature'] ?? '');

        return $provided !== '' && hash_equals($expected, $provided);
    }

    public function queryTransactionStatus(string $providerTransactionId, array $config = []): array
    {
        return [
            'provider_transaction_id' => $providerTransactionId,
            'status' => 'pending',
        ];
    }

    public function refundTransaction(BookingPayment|Payment $payment, float $amount, string $reason, array $config = []): array
    {
        if (! empty($config['simulate_network_error'])) {
            throw new RuntimeException('Koneksi jaringan refund ke Payment Gateway gagal.');
        }

        return [
            'provider_refund_id' => 'SBX-RFD-'.strtoupper(Str::random(8)),
            'amount' => $amount,
            'status' => 'completed',
        ];
    }
}
