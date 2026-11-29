<?php

namespace App\Integrations\Supplier;

use App\Contracts\SupplierOrderProviderInterface;
use App\Models\PurchaseOrder;
use Illuminate\Support\Str;

/**
 * Sandbox Supplier Order Adapter (V2-16) untuk pengujian kontrak API, idempotency, retry, & rekonsiliasi
 * tanpa mengklaim koneksi produksi ke pemasok suku cadang live yang belum siap.
 */
class SandboxSupplierOrderProvider implements SupplierOrderProviderInterface
{
    public function providerName(): string
    {
        return 'sandbox_supplier_api';
    }

    public function submitOrder(PurchaseOrder $po, array $payload, array $options = []): array
    {
        if (! empty($options['simulate_timeout'])) {
            return [
                'accepted' => false,
                'external_order_id' => null,
                'supplier_status' => null,
                'raw_response' => ['error' => 'timeout'],
                'error' => 'Simulated timeout saat mengirim PO ke API pemasok sandbox.',
            ];
        }

        $extId = 'SUP-SBX-'.strtoupper(Str::random(10));

        return [
            'accepted' => true,
            'external_order_id' => $extId,
            'supplier_status' => 'confirmed',
            'raw_response' => [
                'external_order_id' => $extId,
                'status' => 'confirmed',
                'po_number' => $po->po_number,
                'items_count' => count($payload['items'] ?? []),
            ],
            'error' => null,
        ];
    }

    public function queryOrderStatus(string $externalOrderId, array $options = []): array
    {
        $status = (string) ($options['simulated_supplier_status'] ?? 'confirmed');

        return [
            'supplier_status' => $status,
            'raw_response' => [
                'external_order_id' => $externalOrderId,
                'status' => $status,
                'checked_at' => now()->toIso8601String(),
            ],
        ];
    }
}
