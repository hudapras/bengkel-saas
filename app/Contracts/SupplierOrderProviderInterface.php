<?php

namespace App\Contracts;

use App\Models\PurchaseOrder;

interface SupplierOrderProviderInterface
{
    public function providerName(): string;

    /**
     * Mengirim pesanan pembelian ke sistem pemasok secara idempoten.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $options
     * @return array{accepted: bool, external_order_id: ?string, supplier_status: ?string, raw_response: array<string, mixed>, error: ?string}
     */
    public function submitOrder(PurchaseOrder $po, array $payload, array $options = []): array;

    /**
     * Memeriksa status pesanan di sistem pemasok untuk keperluan rekonsiliasi.
     *
     * @param  array<string, mixed>  $options
     * @return array{supplier_status: string, raw_response: array<string, mixed>}
     */
    public function queryOrderStatus(string $externalOrderId, array $options = []): array;
}
