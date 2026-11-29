<?php

namespace App\Services\Inventory;

use App\Models\Branch;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Membuat dokumen perhitungan fisik stok cabang (status awal: pending_approval, menunggu persetujuan Manager/Owner).
     *
     * @param  array<string, mixed>  $data
     */
    public function createOpname(array $data): StockOpname
    {
        return DB::transaction(function () use ($data): StockOpname {
            $tenantId = (int) $this->tenantContext->tenantId();
            $branchId = (int) ($data['branch_id'] ?? $this->tenantContext->branchId());
            $actor = $this->tenantContext->user();

            $branch = Branch::withoutTenantScope()
                ->where('tenant_id', $tenantId)
                ->findOrFail($branchId);

            $rawItems = $data['items'] ?? [];
            if (! is_array($rawItems) || $rawItems === []) {
                throw ValidationException::withMessages([
                    'items' => ['Dokumen Stock Opname wajib memuat minimal satu suku cadang yang dihitung.'],
                ]);
            }

            $opname = StockOpname::query()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branch->id,
                'opname_number' => $this->sequenceService->nextNumber('OPN', $branch->id),
                'opname_date' => $data['opname_date'] ?? now()->toDateString(),
                'status' => 'pending_approval',
                'counted_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            // Urutkan berdasarkan sparepart_id ASC untuk mencegah deadlock
            usort($rawItems, fn ($a, $b) => ((int) $a['sparepart_id']) <=> ((int) $b['sparepart_id']));

            foreach ($rawItems as $row) {
                $physicalQty = round((float) $row['physical_qty'], 2);
                if ($physicalQty < 0) {
                    throw ValidationException::withMessages([
                        'physical_qty' => ['Kuantitas fisik hasil perhitungan tidak boleh negatif.'],
                    ]);
                }

                $inv = $this->inventoryService->ensureLockedBranchInventory($tenantId, $branch->id, (int) $row['sparepart_id']);
                $systemQty = (float) $inv->qty_on_hand;
                $variance = round($physicalQty - $systemQty, 2);

                StockOpnameItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branch->id,
                    'stock_opname_id' => $opname->id,
                    'sparepart_id' => $inv->sparepart_id,
                    'system_qty' => $systemQty,
                    'reserved_qty_snapshot' => (float) $inv->qty_reserved,
                    'physical_qty' => $physicalQty,
                    'variance_qty' => $variance,
                    'unit_cost_snapshot' => (float) $inv->average_cost,
                    'notes' => $row['notes'] ?? null,
                ]);
            }

            $this->auditLogger->log(
                action: 'stock_opname.created',
                module: 'inventory',
                entity: $opname,
                newValues: ['opname_number' => $opname->opname_number, 'items_count' => count($rawItems)],
                branchId: $branch->id,
            );

            return $opname->load(['items.sparepart', 'branch', 'counter']);
        });
    }

    /**
     * Persetujuan atau penolakan dokumen Stock Opname oleh Manager / Owner.
     * Mutasi penyesuaian (stock_adjustment) HANYA dieksekusi saat disetujui!
     */
    public function decideOpname(StockOpname $opname, string $decision, ?string $notes = null): StockOpname
    {
        return DB::transaction(function () use ($opname, $decision, $notes): StockOpname {
            $locked = StockOpname::withoutGlobalScopes()
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($opname->id);

            if ($locked->status !== 'pending_approval') {
                throw ValidationException::withMessages([
                    'status' => ['Hanya dokumen Stock Opname berstatus Menunggu Persetujuan yang dapat diputuskan.'],
                ]);
            }

            $actor = $this->tenantContext->user();

            if ($decision === 'approved') {
                $sortedItems = $locked->items->sortBy('sparepart_id');
                foreach ($sortedItems as $item) {
                    $this->inventoryService->applyOpnameAdjustment(
                        tenantId: $locked->tenant_id,
                        branchId: $locked->branch_id,
                        sparepartId: $item->sparepart_id,
                        physicalQty: (float) $item->physical_qty,
                        notes: "Penyesuaian Stock Opname {$locked->opname_number}".($item->notes ? " ({$item->notes})" : ''),
                        referenceType: StockOpname::class,
                        referenceId: $locked->id,
                    );
                }

                $locked->update([
                    'status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'notes' => $notes ? trim(($locked->notes ? $locked->notes.' | ' : '').$notes) : $locked->notes,
                ]);

                $this->auditLogger->log(
                    action: 'stock_opname.approved',
                    module: 'inventory',
                    entity: $locked,
                    newValues: ['opname_number' => $locked->opname_number, 'status' => 'approved'],
                    branchId: $locked->branch_id,
                );
            } else {
                if ($notes === null || trim($notes) === '') {
                    throw ValidationException::withMessages([
                        'notes' => ['Penolakan Stock Opname wajib menyertakan alasan penolakan.'],
                    ]);
                }

                $locked->update([
                    'status' => 'rejected',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'rejection_reason' => trim($notes),
                ]);

                $this->auditLogger->log(
                    action: 'stock_opname.rejected',
                    module: 'inventory',
                    entity: $locked,
                    newValues: ['opname_number' => $locked->opname_number, 'status' => 'rejected', 'reason' => $notes],
                    branchId: $locked->branch_id,
                );
            }

            return $locked->fresh(['items.sparepart', 'branch', 'counter', 'approver']);
        });
    }
}
