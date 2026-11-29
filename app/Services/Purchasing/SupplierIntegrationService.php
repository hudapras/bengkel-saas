<?php

namespace App\Services\Purchasing;

use App\Contracts\SupplierOrderProviderInterface;
use App\Integrations\Supplier\SandboxSupplierOrderProvider;
use App\Models\PurchaseOrder;
use App\Models\Sparepart;
use App\Models\Supplier;
use App\Models\SupplierOrderSync;
use App\Models\SupplierSkuMapping;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Platform\FeatureFlagService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierIntegrationService
{
    public const FEATURE_FLAG = 'v2_supplier_integration';

    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertSkuMapping(User $actor, Supplier $supplier, array $data): SupplierSkuMapping
    {
        $this->assertEnabledAndPermitted($actor, $supplier->tenant_id);

        $part = Sparepart::withoutGlobalScopes()
            ->where('tenant_id', $actor->tenant_id)
            ->findOrFail((int) $data['sparepart_id']);

        $mapping = SupplierSkuMapping::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $actor->tenant_id,
                'supplier_id' => $supplier->id,
                'sparepart_id' => $part->id,
            ],
            [
                'supplier_sku' => trim((string) $data['supplier_sku']),
                'supplier_unit' => trim((string) ($data['supplier_unit'] ?? $part->unit ?? 'pcs')),
                'conversion_factor' => max(0.0001, (float) ($data['conversion_factor'] ?? 1)),
                'supplier_unit_price' => isset($data['supplier_unit_price']) ? (float) $data['supplier_unit_price'] : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]
        );

        $this->auditLogger->log(
            action: 'supplier_integration.sku_mapped',
            module: 'purchasing',
            entity: $mapping,
            newValues: [
                'supplier_id' => $supplier->id,
                'sparepart_id' => $part->id,
                'supplier_sku' => $mapping->supplier_sku,
            ],
        );

        return $mapping->fresh(['supplier', 'sparepart']);
    }

    /**
     * V2-16: Mengirim PO yang telah disetujui ke adapter pemasok secara idempoten.
     * ATURAN KETAT:
     * - PO wajib sudah berstatus approved/ordered (melalui persetujuan pejabat berwenang).
     * - Kegagalan integrasi TIDAK menghilangkan PO lokal.
     * - Pengiriman PO TIDAK menambah stok gudang (stok hanya bertambah via GoodsReceipt sah).
     *
     * @param  array<string, mixed>  $options
     */
    public function dispatchPurchaseOrder(User $actor, PurchaseOrder $po, array $options = []): SupplierOrderSync
    {
        $this->assertEnabledAndPermitted($actor, $po->tenant_id);

        if (! $actor->canAccessBranch($po->branch_id)) {
            throw new AuthorizationException('Anda tidak memiliki izin mengirim PO untuk cabang ini.');
        }

        if (! in_array($po->status, ['approved', 'ordered'], true)) {
            throw ValidationException::withMessages([
                'purchase_order' => ['Pesanan pembelian wajib disetujui (approved) terlebih dahulu sebelum dikirim ke sistem pemasok.'],
            ]);
        }

        $idempotencyKey = trim((string) ($options['idempotency_key'] ?? ('SUP-PO-'.$po->uuid)));

        return DB::transaction(function () use ($actor, $po, $idempotencyKey, $options): SupplierOrderSync {
            $existing = SupplierOrderSync::withoutGlobalScopes()
                ->where('tenant_id', $po->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->sync_status === 'synced') {
                return $existing;
            }

            $po->loadMissing(['items.sparepart', 'supplier']);
            $mappings = SupplierSkuMapping::withoutGlobalScopes()
                ->where('tenant_id', $po->tenant_id)
                ->where('supplier_id', $po->supplier_id)
                ->where('is_active', true)
                ->get()
                ->keyBy('sparepart_id');

            $itemsPayload = $po->items->map(function ($it) use ($mappings): array {
                $map = $mappings->get($it->sparepart_id);

                return [
                    'local_sku' => $it->sparepart?->sku,
                    'supplier_sku' => $map?->supplier_sku ?? $it->sparepart?->sku,
                    'qty_ordered' => (float) $it->qty_ordered,
                    'supplier_unit' => $map?->supplier_unit ?? ($it->sparepart?->unit ?? 'pcs'),
                    'conversion_factor' => $map ? (float) $map->conversion_factor : 1.0,
                    'unit_cost' => (float) $it->unit_cost,
                ];
            })->values()->all();

            $requestPayload = [
                'idempotency_key' => $idempotencyKey,
                'po_number' => $po->po_number,
                'supplier_code' => $po->supplier?->code,
                'items' => $itemsPayload,
            ];

            $provider = $this->resolveProvider();
            $sync = $existing ?? SupplierOrderSync::withoutGlobalScopes()->create([
                'tenant_id' => $po->tenant_id,
                'branch_id' => $po->branch_id,
                'purchase_order_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'provider' => $provider->providerName(),
                'idempotency_key' => $idempotencyKey,
                'sync_status' => 'queued',
                'local_po_status_snapshot' => $po->status,
                'reconciliation_status' => 'pending',
                'attempts' => 0,
                'max_attempts' => 3,
                'request_payload' => $requestPayload,
            ]);

            if ($sync->attempts >= $sync->max_attempts) {
                throw ValidationException::withMessages([
                    'sync' => ['Batas maksimum percobaan sinkronisasi pesanan ke pemasok telah tercapai.'],
                ]);
            }

            $res = $provider->submitOrder($po, $requestPayload, $options);
            $newAttempts = $sync->attempts + 1;

            if ($res['accepted'] && ! empty($res['external_order_id'])) {
                $sync->update([
                    'external_order_id' => $res['external_order_id'],
                    'sync_status' => 'synced',
                    'supplier_status' => $res['supplier_status'],
                    'reconciliation_status' => 'matched',
                    'attempts' => $newAttempts,
                    'response_payload' => $res['raw_response'],
                    'last_error' => null,
                    'synced_at' => now(),
                ]);
            } else {
                // Kegagalan integrasi TIDAK menghilangkan PO lokal!
                $sync->update([
                    'sync_status' => 'failed',
                    'attempts' => $newAttempts,
                    'response_payload' => $res['raw_response'],
                    'last_error' => $res['error'] ?? 'Gagal mengirim pesanan ke pemasok.',
                ]);
            }

            $this->auditLogger->log(
                action: $res['accepted'] ? 'supplier_integration.po_synced' : 'supplier_integration.po_sync_failed',
                module: 'purchasing',
                entity: $sync,
                newValues: [
                    'po_number' => $po->po_number,
                    'external_order_id' => $sync->external_order_id,
                    'sync_status' => $sync->sync_status,
                    'attempts' => $sync->attempts,
                ],
                branchId: $po->branch_id,
            );

            return $sync->fresh();
        });
    }

    public function reconcileStatus(User $actor, SupplierOrderSync $sync, ?string $simulatedSupplierStatus = null): SupplierOrderSync
    {
        $this->assertEnabledAndPermitted($actor, $sync->tenant_id);

        if (! $sync->external_order_id) {
            throw ValidationException::withMessages([
                'sync' => ['Pesanan belum memiliki external_order_id dari pemasok untuk direkonsiliasi.'],
            ]);
        }

        $po = PurchaseOrder::withoutGlobalScopes()->findOrFail($sync->purchase_order_id);
        $provider = $this->resolveProvider();
        $res = $provider->queryOrderStatus($sync->external_order_id, [
            'simulated_supplier_status' => $simulatedSupplierStatus,
        ]);

        $supplierStatus = $res['supplier_status'];
        $expectedMatchMap = [
            'approved' => ['confirmed', 'processing'],
            'ordered' => ['confirmed', 'processing', 'shipped'],
            'partially_received' => ['shipped', 'partially_delivered'],
            'received' => ['delivered', 'completed'],
            'cancelled' => ['cancelled'],
        ];
        $allowedSupplierStatuses = $expectedMatchMap[$po->status] ?? [];
        $reconciliationStatus = in_array($supplierStatus, $allowedSupplierStatuses, true) ? 'matched' : 'mismatch';

        $sync->update([
            'local_po_status_snapshot' => $po->status,
            'supplier_status' => $supplierStatus,
            'reconciliation_status' => $reconciliationStatus,
            'response_payload' => $res['raw_response'],
            'reconciled_at' => now(),
        ]);

        $this->auditLogger->log(
            action: 'supplier_integration.po_reconciled',
            module: 'purchasing',
            entity: $sync,
            newValues: [
                'local_po_status' => $po->status,
                'supplier_status' => $supplierStatus,
                'reconciliation_status' => $reconciliationStatus,
            ],
            branchId: $sync->branch_id,
        );

        return $sync->fresh();
    }

    private function resolveProvider(): SupplierOrderProviderInterface
    {
        return app(SandboxSupplierOrderProvider::class);
    }

    private function assertEnabledAndPermitted(User $actor, int $tenantId): void
    {
        if ((int) $actor->tenant_id !== $tenantId) {
            throw new AuthorizationException('Akses integrasi pemasok lintas tenant ditolak.');
        }

        if (! $this->featureFlagService->isEnabled(self::FEATURE_FLAG, $actor->tenant_id)) {
            throw new AuthorizationException('Fitur Integrasi Pemasok (V2-16) belum diaktifkan untuk tenant ini.');
        }

        if (! $actor->hasPermissionTo('purchasing.manage') && ! $actor->isOwner() && ! $actor->hasRole('manager')) {
            throw new AuthorizationException('Anda tidak memiliki izin mengelola integrasi pemesanan pemasok.');
        }
    }
}
