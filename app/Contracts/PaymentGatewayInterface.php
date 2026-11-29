<?php

namespace App\Contracts;

use App\Models\BookingPayment;
use App\Models\Payment;

interface PaymentGatewayInterface
{
    public function providerName(): string;

    /**
     * Membuat sesi pembayaran online (DP Booking maupun Pelunasan/Parsial Invoice) pada konektor gateway yang sama.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function createPaymentSession(BookingPayment|Payment $payment, array $config = []): array;

    /**
     * Verifikasi signature HMAC-SHA256 webhook dari provider.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     */
    public function verifyWebhookSignature(string $rawPayload, array $headers, array $config = []): bool;

    /**
     * Memeriksa status transaksi langsung ke provider.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function queryTransactionStatus(string $providerTransactionId, array $config = []): array;

    /**
     * Mengajukan pengembalian dana (refund) pada provider untuk DP Booking maupun Pembayaran Invoice.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function refundTransaction(BookingPayment|Payment $payment, float $amount, string $reason, array $config = []): array;
}
