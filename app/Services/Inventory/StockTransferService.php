<?php

namespace App\Services\Inventory;

use App\Models\Branch;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Membuat & mengirim transfer stok dari cabang asal (from_branch_id) menuju cabang tujuan (to_branch_id).
     * Stok cabang asal langsung dikurangi (status = in_transit), namun stok cabang tujuan BELUM bertambah
     * sehingga barang dalam perjalanan tidak dapat dipakai sebelum cabang penerima mengonfirmasi!
     *
     * @param  array<string, mixed>  $data
     */
    public function createAndDispatch(array $data): StockTransfer
    {
        return DB::transaction(function () use ($data): StockTransfer {
            $tenantId = (int) $this->tenantContext->tenantId();
            $actor = $this->tenantContext->user();

            $fromBranchId = (int) $data['from_branch_id'];
            $toBranchId = (int) $data['to_branch_id'];

            if ($fromBranchId === $toBranchId) {
                throw ValidationException::withMessages([
                    'to_branch_id' => ['Cabang tujuan tidak boleh sama dengan cabang pengirim.'],
                ]);
            }

            $fromBranch = Branch::withoutTenantScope()->where('tenant_id', $tenantId)->findOrFail($fromBranchId);
            $toBranch = Branch::withoutTenantScope()->where('tenant_id', $tenantId)->findOrFail($toBranchId);

            $rawItems = $data['items'] ?? [];
            if (! is_array($rawItems) || $rawItems === []) {
                throw ValidationException::withMessages([
                    'items' => ['Transfer stok wajib memuat minimal satu suku cadang.'],
                ]);
            }

            $transfer = StockTransfer::query()->create([
                'tenant_id' => $tenantId,
                'transfer_number' => $this->sequenceService->nextNumber('TRF', $fromBranch->id),
                'from_branch_id' => $fromBranch->id,
                'to_branch_id' => $toBranch->id,
                'status' => 'in_transit',
                'created_by' => $actor->id,
                'dispatched_by' => $actor->id,
                'dispatched_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            usort($rawItems, fn ($a, $b) => ((int) $a['sparepart_id']) <=> ((int) $b['sparepart_id']));

            foreach ($rawItems as $row) {
                $qty = round((float) ($row['qty'] ?? $row['qty_dispatched'] ?? 0), 2);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        'qty' => ['Kuantitas barang yang dikirim harus lebih besar dari nol.'],
                    ]);
                }

                $sourceInv = $this->inventoryService->ensureLockedBranchInventory($tenantId, $fromBranch->id, (int) $row['sparepart_id']);
                $unitCostSnapshot = (float) $sourceInv->average_cost;

                // Kurangi stok fisik cabang pengirim (menolak otomatis jika stok tersedia kurang!)
                $this->inventoryService->recordStockOut(
                    branchId: $fromBranch->id,
                    sparepartId: (int) $row['sparepart_id'],
                    qty: $qty,
                    movementType: 'stock_transfer_out',
                    notes: "Pengiriman transfer {$transfer->transfer_number} ke {$toBranch->name}.",
                    referenceType: StockTransfer::class,
                    referenceId: $transfer->id,
                );

                StockTransferItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'stock_transfer_id' => $transfer->id,
                    'sparepart_id' => (int) $row['sparepart_id'],
                    'qty_requested' => $qty,
                    'qty_dispatched' => $qty,
                    'qty_received' => 0,
                    'unit_cost_snapshot' => $unitCostSnapshot,
                    'notes' => $row['notes'] ?? null,
                ]);
            }

            $this->auditLogger->log(
                action: 'stock_transfer.dispatched',
                module: 'inventory',
                entity: $transfer,
                newValues: [
                    'transfer_number' => $transfer->transfer_number,
                    'from_branch' => $fromBranch->branch_code,
                    'to_branch' => $toBranch->branch_code,
                    'status' => 'in_transit',
                ],
                branchId: $fromBranch->id,
            );

            return $transfer->load(['items.sparepart', 'fromBranch', 'toBranch']);
        });
    }

    /**
     * ATURAN WAJIB #12: Konfirmasi penerimaan barang oleh petugas cabang penerima (to_branch_id).
     */
    public function confirmReceipt(StockTransfer $transfer, ?string $receiveNotes = null): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $receiveNotes): StockTransfer {
            $locked = StockTransfer::withoutGlobalScopes()
                ->with(['items', 'fromBranch', 'toBranch'])
                ->lockForUpdate()
                ->findOrFail($transfer->id);

            if ($locked->status !== 'in_transit') {
                throw ValidationException::withMessages([
                    'status' => ['Hanya pengiriman berstatus Dalam Perjalanan (in_transit) yang dapat dikonfirmasi penerimaannya.'],
                ]);
            }

            $actor = $this->tenantContext->user();

            foreach ($locked->items->sortBy('sparepart_id') as $item) {
                $qtyReceived = (float) $item->qty_dispatched;

                $this->inventoryService->recordStockIn(
                    branchId: $locked->to_branch_id,
                    sparepartId: $item->sparepart_id,
                    qty: $qtyReceived,
                    unitCost: (float) $item->unit_cost_snapshot,
                    movementType: 'stock_transfer_in',
                    notes: "Penerimaan transfer {$locked->transfer_number} dari {$locked->fromBranch?->name}.",
                    referenceType: StockTransfer::class,
                    referenceId: $locked->id,
                );

                $item->update(['qty_received' => $qtyReceived]);
            }

            $locked->update([
                'status' => 'received',
                'received_by' => $actor->id,
                'received_at' => now(),
                'receive_notes' => $receiveNotes,
            ]);

            $this->auditLogger->log(
                action: 'stock_transfer.received',
                module: 'inventory',
                entity: $locked,
                newValues: [
                    'transfer_number' => $locked->transfer_number,
                    'status' => 'received',
                    'received_by' => $actor->id,
                ],
                branchId: $locked->to_branch_id,
            );

            return $locked->fresh(['items.sparepart', 'fromBranch', 'toBranch', 'dispatcher', 'receiver']);
        });
    }
}
