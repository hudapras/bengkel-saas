<?php

namespace App\Services\Inventory;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Sparepart;
use App\Models\SparepartCategory;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCategory(array $data): SparepartCategory
    {
        $category = SparepartCategory::query()->create([
            'tenant_id' => $this->tenantContext->tenantId(),
            'parent_id' => $data['parent_id'] ?? null,
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->auditLogger->log(
            action: 'sparepart_category.created',
            module: 'inventory',
            entity: $category,
            newValues: ['code' => $category->code, 'name' => $category->name],
        );

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSparepart(array $data): Sparepart
    {
        return DB::transaction(function () use ($data): Sparepart {
            $tenantId = $this->tenantContext->tenantId();

            $sparepart = Sparepart::query()->create([
                'tenant_id' => $tenantId,
                'category_id' => $data['category_id'] ?? null,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => ! empty($data['barcode']) ? trim((string) $data['barcode']) : null,
                'name' => trim((string) $data['name']),
                'brand' => $data['brand'] ?? null,
                'unit' => $data['unit'] ?? 'pcs',
                'cost_price' => max(0, (float) ($data['cost_price'] ?? 0)),
                'selling_price' => max(0, (float) ($data['selling_price'] ?? 0)),
                'default_min_stock' => max(0, (float) ($data['default_min_stock'] ?? 0)),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'notes' => $data['notes'] ?? null,
            ]);

            // Jika disertai saldo stok awal cabang pada pembuatan master
            if (! empty($data['initial_qty']) && (float) $data['initial_qty'] > 0) {
                $branchId = (int) ($data['branch_id'] ?? $this->tenantContext->branchId());
                if ($branchId > 0) {
                    $this->recordStockIn(
                        branchId: $branchId,
                        sparepartId: $sparepart->id,
                        qty: (float) $data['initial_qty'],
                        unitCost: (float) $sparepart->cost_price,
                        movementType: 'opening_balance',
                        notes: 'Saldo stok awal saat pendaftaran master suku cadang.',
                    );
                }
            }

            $this->auditLogger->log(
                action: 'sparepart.created',
                module: 'inventory',
                entity: $sparepart,
                newValues: ['sku' => $sparepart->sku, 'name' => $sparepart->name, 'selling_price' => $sparepart->selling_price],
            );

            return $sparepart;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSparepart(Sparepart $sparepart, array $data): Sparepart
    {
        $old = $sparepart->only(['sku', 'name', 'cost_price', 'selling_price', 'default_min_stock', 'is_active']);

        $sparepart->update([
            'category_id' => array_key_exists('category_id', $data) ? $data['category_id'] : $sparepart->category_id,
            'sku' => isset($data['sku']) ? strtoupper(trim((string) $data['sku'])) : $sparepart->sku,
            'barcode' => array_key_exists('barcode', $data) ? $data['barcode'] : $sparepart->barcode,
            'name' => isset($data['name']) ? trim((string) $data['name']) : $sparepart->name,
            'brand' => array_key_exists('brand', $data) ? $data['brand'] : $sparepart->brand,
            'unit' => $data['unit'] ?? $sparepart->unit,
            'cost_price' => isset($data['cost_price']) ? max(0, (float) $data['cost_price']) : $sparepart->cost_price,
            'selling_price' => isset($data['selling_price']) ? max(0, (float) $data['selling_price']) : $sparepart->selling_price,
            'default_min_stock' => isset($data['default_min_stock']) ? max(0, (float) $data['default_min_stock']) : $sparepart->default_min_stock,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $sparepart->is_active,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $sparepart->notes,
        ]);

        $this->auditLogger->log(
            action: 'sparepart.updated',
            module: 'inventory',
            entity: $sparepart,
            oldValues: $old,
            newValues: $sparepart->only(['sku', 'name', 'cost_price', 'selling_price', 'default_min_stock', 'is_active']),
        );

        return $sparepart->refresh();
    }

    /**
     * Mengatur batas stok minimum spesifik per suku cadang dan cabang.
     */
    public function updateBranchMinStock(int $branchId, int $sparepartId, float $minStock, ?string $rackLocation = null): BranchInventory
    {
        if ($minStock < 0) {
            throw ValidationException::withMessages([
                'min_stock' => ['Batas stok minimum cabang tidak boleh negatif.'],
            ]);
        }

        return DB::transaction(function () use ($branchId, $sparepartId, $minStock, $rackLocation): BranchInventory {
            $tenantId = (int) ($this->tenantContext->tenantId() ?? Branch::withoutTenantScope()->whereKey($branchId)->value('tenant_id'));
            $inv = $this->ensureLockedBranchInventory($tenantId, $branchId, $sparepartId);
            $oldMin = (float) $inv->min_stock;

            $inv->update([
                'min_stock' => round($minStock, 2),
                'rack_location' => $rackLocation ?? $inv->rack_location,
            ]);

            $this->auditLogger->log(
                action: 'inventory.min_stock_updated',
                module: 'inventory',
                entity: $inv,
                oldValues: ['min_stock' => $oldMin],
                newValues: ['min_stock' => round($minStock, 2), 'sparepart_id' => $sparepartId],
                branchId: $branchId,
            );

            return $inv->fresh(['sparepart', 'branch']);
        });
    }

    /**
     * Mengambil dan mengunci baris branch_inventories (SELECT ... FOR UPDATE) untuk menjamin konsistensi konkurensi.
     */
    public function ensureLockedBranchInventory(int $tenantId, int $branchId, int $sparepartId): BranchInventory
    {
        $sparepart = Sparepart::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($sparepartId);

        $branch = Branch::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->findOrFail($branchId);

        $existing = BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('sparepart_id', $sparepart->id)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            return $existing;
        }

        BranchInventory::withoutGlobalScopes()->firstOrCreate(
            ['branch_id' => $branch->id, 'sparepart_id' => $sparepart->id],
            [
                'tenant_id' => $tenantId,
                'qty_on_hand' => 0,
                'qty_reserved' => 0,
                'min_stock' => $sparepart->default_min_stock,
                'average_cost' => $sparepart->cost_price,
            ]
        );

        return BranchInventory::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('sparepart_id', $sparepart->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Mencatat penambahan stok fisik cabang (stock_in / opening_balance / stock_transfer_in) & memperbarui HPP rata-rata tertimbang.
     */
    public function recordStockIn(
        int $branchId,
        int $sparepartId,
        float $qty,
        ?float $unitCost = null,
        string $movementType = 'stock_in',
        ?string $notes = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $rackLocation = null,
    ): StockMovement {
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'qty' => ['Kuantitas stok masuk harus lebih besar dari nol.'],
            ]);
        }

        return DB::transaction(function () use ($branchId, $sparepartId, $qty, $unitCost, $movementType, $notes, $referenceType, $referenceId, $rackLocation): StockMovement {
            $tenantId = (int) ($this->tenantContext->tenantId() ?? Branch::withoutTenantScope()->whereKey($branchId)->value('tenant_id'));
            $inv = $this->ensureLockedBranchInventory($tenantId, $branchId, $sparepartId);
            $sparepart = Sparepart::withoutGlobalScopes()->findOrFail($sparepartId);

            $qtyBefore = (float) $inv->qty_on_hand;
            $resBefore = (float) $inv->qty_reserved;
            $effectiveCost = $unitCost !== null ? max(0, $unitCost) : (float) ($inv->average_cost > 0 ? $inv->average_cost : $sparepart->cost_price);

            $qtyAfter = round($qtyBefore + $qty, 2);
            $newAvgCost = $qtyAfter > 0
                ? round((($qtyBefore * (float) $inv->average_cost) + ($qty * $effectiveCost)) / $qtyAfter, 2)
                : $effectiveCost;

            $inv->update([
                'qty_on_hand' => $qtyAfter,
                'average_cost' => $newAvgCost,
                'rack_location' => $rackLocation ?? $inv->rack_location,
            ]);

            $movement = $this->appendMovement(
                inv: $inv,
                movementType: $movementType,
                qtyChange: $qty,
                reservedChange: 0,
                qtyBefore: $qtyBefore,
                qtyAfter: $qtyAfter,
                reservedBefore: $resBefore,
                reservedAfter: $resBefore,
                unitCost: $effectiveCost,
                notes: $notes ?? 'Penambahan stok gudang cabang.',
                referenceType: $referenceType,
                referenceId: $referenceId,
            );

            $this->auditLogger->log(
                action: 'inventory.'.$movementType,
                module: 'inventory',
                entity: $movement,
                newValues: [
                    'sku' => $sparepart->sku,
                    'qty_change' => $qty,
                    'qty_after' => $qtyAfter,
                    'unit_cost' => $effectiveCost,
                ],
                branchId: $branchId,
            );

            return $movement;
        });
    }

    /**
     * Mencatat pengeluaran stok fisik cabang (stock_out / stock_transfer_out) dengan larangan keras stok negatif & perlindungan reservasi aktif!
     */
    public function recordStockOut(
        int $branchId,
        int $sparepartId,
        float $qty,
        string $movementType = 'stock_out',
        ?string $notes = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'qty' => ['Kuantitas stok keluar harus lebih besar dari nol.'],
            ]);
        }

        return DB::transaction(function () use ($branchId, $sparepartId, $qty, $movementType, $notes, $referenceType, $referenceId): StockMovement {
            $tenantId = (int) ($this->tenantContext->tenantId() ?? Branch::withoutTenantScope()->whereKey($branchId)->value('tenant_id'));
            $inv = $this->ensureLockedBranchInventory($tenantId, $branchId, $sparepartId);
            $sparepart = Sparepart::withoutGlobalScopes()->findOrFail($sparepartId);

            $available = $inv->availableQty();
            if ($qty > $available) {
                throw ValidationException::withMessages([
                    'qty' => ["Stok tersedia '{$sparepart->name}' tidak mencukupi (Tersedia bebas: {$available}, Dibutuhkan: {$qty}). Stok negatif dilarang."],
                ]);
            }

            $qtyBefore = (float) $inv->qty_on_hand;
            $resBefore = (float) $inv->qty_reserved;
            $qtyAfter = round($qtyBefore - $qty, 2);

            $inv->update([
                'qty_on_hand' => $qtyAfter,
            ]);

            $movement = $this->appendMovement(
                inv: $inv,
                movementType: $movementType,
                qtyChange: -$qty,
                reservedChange: 0,
                qtyBefore: $qtyBefore,
                qtyAfter: $qtyAfter,
                reservedBefore: $resBefore,
                reservedAfter: $resBefore,
                unitCost: (float) $inv->average_cost,
                notes: $notes ?? 'Pengeluaran stok gudang cabang.',
                referenceType: $referenceType,
                referenceId: $referenceId,
            );

            $this->auditLogger->log(
                action: 'inventory.'.$movementType,
                module: 'inventory',
                entity: $movement,
                newValues: [
                    'sku' => $sparepart->sku,
                    'qty_change' => -$qty,
                    'qty_after' => $qtyAfter,
                ],
                branchId: $branchId,
            );

            return $movement;
        });
    }

    /**
     * ATURAN WAJIB #3: Reservasi suku cadang untuk item Work Order yang telah disetujui.
     * Reservasi HANYA menambah qty_reserved dan TIDAK mengurangi qty_on_hand sebelum benar-benar dipakai!
     */
    public function reserveForWorkOrderItem(
        WorkOrder $workOrder,
        WorkOrderItem $woItem,
        ?int $estimateVersionId = null,
        bool $allowPartialOnAutoApprove = false,
    ): ?StockReservation {
        if ($woItem->item_type !== 'sparepart' || ! $woItem->source_item_id || $woItem->work_status === 'cancelled') {
            return null;
        }

        return DB::transaction(function () use ($workOrder, $woItem, $estimateVersionId, $allowPartialOnAutoApprove): StockReservation {
            $inv = $this->ensureLockedBranchInventory($workOrder->tenant_id, $workOrder->branch_id, (int) $woItem->source_item_id);

            $existing = StockReservation::withoutGlobalScopes()
                ->where('work_order_id', $workOrder->id)
                ->where('work_order_item_id', $woItem->id)
                ->where('status', '!=', 'released')
                ->lockForUpdate()
                ->first();

            $netConsumed = $existing ? max(0, round((float) $existing->qty_consumed - (float) $existing->qty_returned, 2)) : 0.0;
            $currentlyLocked = $existing ? $existing->activeLockedQty() : 0.0;
            $alreadyCovered = round($netConsumed + $currentlyLocked, 2);
            $requestedTotal = (float) $woItem->qty;
            $additionalNeeded = max(0, round($requestedTotal - $alreadyCovered, 2));

            if ($additionalNeeded <= 0 && $existing) {
                return $existing;
            }

            $available = $inv->availableQty();
            if (! $allowPartialOnAutoApprove && $available < $additionalNeeded) {
                throw ValidationException::withMessages([
                    'qty' => ["Stok tersedia '{$woItem->item_name}' tidak mencukupi untuk direservasi (Tersedia: {$available}, Dibutuhkan: {$additionalNeeded})."],
                ]);
            }

            $toLockNow = $allowPartialOnAutoApprove ? min($available, $additionalNeeded) : $additionalNeeded;
            $qtyOnHand = (float) $inv->qty_on_hand;
            $resBefore = (float) $inv->qty_reserved;
            $resAfter = round($resBefore + $toLockNow, 2);

            if ($toLockNow > 0) {
                $inv->update(['qty_reserved' => $resAfter]);
            }

            $totalLockedAfter = round($currentlyLocked + $toLockNow, 2);
            $newStatus = round($netConsumed + $totalLockedAfter, 2) >= $requestedTotal ? 'reserved' : 'partial_shortage';

            if ($existing) {
                $existing->update([
                    'estimate_version_id' => $estimateVersionId ?? $existing->estimate_version_id,
                    'qty_requested' => $requestedTotal,
                    'qty_reserved' => round((float) $existing->qty_reserved + $toLockNow, 2),
                    'status' => $newStatus,
                ]);
                $reservation = $existing->refresh();
            } else {
                $reservation = StockReservation::withoutGlobalScopes()->create([
                    'tenant_id' => $workOrder->tenant_id,
                    'branch_id' => $workOrder->branch_id,
                    'branch_inventory_id' => $inv->id,
                    'sparepart_id' => $inv->sparepart_id,
                    'work_order_id' => $workOrder->id,
                    'work_order_item_id' => $woItem->id,
                    'estimate_version_id' => $estimateVersionId,
                    'qty_requested' => $requestedTotal,
                    'qty_reserved' => $toLockNow,
                    'status' => $newStatus,
                    'reserved_by' => $this->tenantContext->user()?->id,
                    'notes' => "Reservasi suku cadang untuk WO {$workOrder->wo_number}.",
                ]);
            }

            if ($toLockNow > 0) {
                $this->appendMovement(
                    inv: $inv,
                    movementType: 'reservation',
                    qtyChange: 0,
                    reservedChange: $toLockNow,
                    qtyBefore: $qtyOnHand,
                    qtyAfter: $qtyOnHand,
                    reservedBefore: $resBefore,
                    reservedAfter: $resAfter,
                    unitCost: (float) $inv->average_cost,
                    notes: "Reservasi untuk WO {$workOrder->wo_number} ({$woItem->item_name}).",
                    referenceType: StockReservation::class,
                    referenceId: $reservation->id,
                );
            }

            return $reservation;
        });
    }

    /**
     * Dipanggil otomatis ketika versi estimasi disetujui: mengunci suku cadang dalam urutan sparepart_id ASC (bebas deadlock).
     *
     * @return list<StockReservation>
     */
    public function reserveApprovedWorkOrderParts(WorkOrder $workOrder, ?int $estimateVersionId = null): array
    {
        $approvedPartItems = WorkOrderItem::withoutGlobalScopes()
            ->where('work_order_id', $workOrder->id)
            ->where('item_type', 'sparepart')
            ->whereNotNull('source_item_id')
            ->where('is_approved', true)
            ->where('work_status', '!=', 'cancelled')
            ->orderBy('source_item_id')
            ->orderBy('id')
            ->get();

        $results = [];
        foreach ($approvedPartItems as $woItem) {
            $res = $this->reserveForWorkOrderItem(
                workOrder: $workOrder,
                woItem: $woItem,
                estimateVersionId: $estimateVersionId,
                allowPartialOnAutoApprove: true,
            );
            if ($res) {
                $results[] = $res;
            }
        }

        return $results;
    }

    /**
     * ATURAN WAJIB #4 & #6: Pengeluaran/pemakaian aktual suku cadang ke Work Order.
     * Baru pada tahap ini qty_on_hand berkurang (sekaligus mengurangi kunci qty_reserved yang dipakai).
     *
     * @param  array<string, mixed>  $data
     */
    public function consumeForWorkOrder(WorkOrder $workOrder, array $data): StockMovement
    {
        return DB::transaction(function () use ($workOrder, $data): StockMovement {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if (in_array($lockedWo->status, [WorkOrderStatus::Completed->value, WorkOrderStatus::Cancelled->value], true)) {
                throw ValidationException::withMessages([
                    'work_order' => ['Tidak dapat mengeluarkan suku cadang pada Work Order yang sudah selesai atau dibatalkan.'],
                ]);
            }

            if (! $lockedWo->has_approved_estimate) {
                throw ValidationException::withMessages([
                    'work_order' => ['Suku cadang tidak dapat dikeluarkan untuk Work Order sebelum estimasi disetujui pelanggan.'],
                ]);
            }

            $reservation = null;
            $woItem = null;

            if (! empty($data['stock_reservation_id'])) {
                $reservation = StockReservation::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $data['stock_reservation_id']);
                $sparepartId = $reservation->sparepart_id;
                if ($reservation->work_order_item_id) {
                    $woItem = WorkOrderItem::withoutGlobalScopes()->lockForUpdate()->find($reservation->work_order_item_id);
                }
            } elseif (! empty($data['work_order_item_id'])) {
                $woItem = WorkOrderItem::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $data['work_order_item_id']);

                if ($woItem->item_type !== 'sparepart' || ! $woItem->source_item_id) {
                    throw ValidationException::withMessages([
                        'work_order_item_id' => ['Item Work Order ini bukan suku cadang katalog gudang.'],
                    ]);
                }
                if (! $woItem->is_approved) {
                    throw ValidationException::withMessages([
                        'work_order_item_id' => ['Item suku cadang tambahan ini belum disetujui pelanggan.'],
                    ]);
                }

                $sparepartId = (int) $woItem->source_item_id;
                $reservation = StockReservation::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->where('work_order_item_id', $woItem->id)
                    ->where('status', '!=', 'released')
                    ->lockForUpdate()
                    ->first();
            } else {
                $sparepartId = (int) $data['sparepart_id'];
            }

            $qty = isset($data['qty'])
                ? (float) $data['qty']
                : ($reservation ? max(0, round((float) $reservation->qty_requested - (float) $reservation->qty_consumed, 2)) : 0.0);

            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    'qty' => ['Kuantitas pemakaian suku cadang harus lebih besar dari nol.'],
                ]);
            }

            $inv = $this->ensureLockedBranchInventory($lockedWo->tenant_id, $lockedWo->branch_id, $sparepartId);
            $sparepart = Sparepart::withoutGlobalScopes()->findOrFail($sparepartId);

            $lockedByThisRes = $reservation ? $reservation->activeLockedQty() : 0.0;
            $freeAvailable = $inv->availableQty();
            $maxUsable = round($lockedByThisRes + $freeAvailable, 2);

            if ($qty > $maxUsable) {
                throw ValidationException::withMessages([
                    'qty' => ["Stok fisik '{$sparepart->name}' tidak mencukupi untuk dikeluarkan ke WO (Dapat dipakai: {$maxUsable}, Diminta: {$qty})."],
                ]);
            }

            $deductFromReserved = min($qty, $lockedByThisRes);
            $qtyBefore = (float) $inv->qty_on_hand;
            $resBefore = (float) $inv->qty_reserved;
            $qtyAfter = round($qtyBefore - $qty, 2);
            $resAfter = round($resBefore - $deductFromReserved, 2);

            $inv->update([
                'qty_on_hand' => $qtyAfter,
                'qty_reserved' => $resAfter,
            ]);

            if (! $reservation) {
                $reservation = StockReservation::withoutGlobalScopes()->create([
                    'tenant_id' => $lockedWo->tenant_id,
                    'branch_id' => $lockedWo->branch_id,
                    'branch_inventory_id' => $inv->id,
                    'sparepart_id' => $sparepart->id,
                    'work_order_id' => $lockedWo->id,
                    'work_order_item_id' => $woItem?->id,
                    'qty_requested' => $qty,
                    'qty_reserved' => 0,
                    'qty_consumed' => $qty,
                    'status' => 'consumed',
                    'reserved_by' => $this->tenantContext->user()?->id,
                    'notes' => $data['notes'] ?? "Pemakaian langsung pada WO {$lockedWo->wo_number}.",
                ]);
            } else {
                $newConsumed = round((float) $reservation->qty_consumed + $qty, 2);
                $remainingLock = max(0, round((float) $reservation->qty_reserved - $newConsumed - (float) $reservation->qty_released, 2));
                $reservation->update([
                    'qty_consumed' => $newConsumed,
                    'status' => ($remainingLock <= 0 && $newConsumed >= (float) $reservation->qty_requested) ? 'consumed' : 'partially_consumed',
                ]);
            }

            if ($woItem) {
                $woItem->update([
                    'unit_cost_snapshot' => (float) $inv->average_cost,
                ]);
            }

            $movement = $this->appendMovement(
                inv: $inv,
                movementType: 'wo_consumption',
                qtyChange: -$qty,
                reservedChange: -$deductFromReserved,
                qtyBefore: $qtyBefore,
                qtyAfter: $qtyAfter,
                reservedBefore: $resBefore,
                reservedAfter: $resAfter,
                unitCost: (float) $inv->average_cost,
                notes: $data['notes'] ?? "Pemakaian suku cadang pada WO {$lockedWo->wo_number}.",
                referenceType: WorkOrder::class,
                referenceId: $lockedWo->id,
            );

            $this->auditLogger->log(
                action: 'inventory.wo_consumption',
                module: 'inventory',
                entity: $movement,
                newValues: [
                    'wo_number' => $lockedWo->wo_number,
                    'sku' => $sparepart->sku,
                    'qty_consumed' => $qty,
                    'qty_after' => $qtyAfter,
                ],
                branchId: $lockedWo->branch_id,
            );

            return $movement;
        });
    }

    /**
     * Retur/pengembalian suku cadang yang tidak terpakai dari Work Order kembali ke gudang cabang.
     */
    public function returnConsumedPart(StockReservation $reservation, float $qty, ?string $notes = null): StockMovement
    {
        return DB::transaction(function () use ($reservation, $qty, $notes): StockMovement {
            $lockedRes = StockReservation::withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);
            $maxReturnable = max(0, round((float) $lockedRes->qty_consumed - (float) $lockedRes->qty_returned, 2));

            if ($qty <= 0 || $qty > $maxReturnable) {
                throw ValidationException::withMessages([
                    'qty' => ["Kuantitas retur tidak valid (maksimal dapat diretur: {$maxReturnable})."],
                ]);
            }

            $inv = $this->ensureLockedBranchInventory($lockedRes->tenant_id, $lockedRes->branch_id, $lockedRes->sparepart_id);
            $qtyBefore = (float) $inv->qty_on_hand;
            $resBefore = (float) $inv->qty_reserved;
            $qtyAfter = round($qtyBefore + $qty, 2);

            $inv->update(['qty_on_hand' => $qtyAfter]);

            $lockedRes->update([
                'qty_returned' => round((float) $lockedRes->qty_returned + $qty, 2),
            ]);

            $wo = WorkOrder::withoutGlobalScopes()->find($lockedRes->work_order_id);

            $movement = $this->appendMovement(
                inv: $inv,
                movementType: 'wo_return',
                qtyChange: $qty,
                reservedChange: 0,
                qtyBefore: $qtyBefore,
                qtyAfter: $qtyAfter,
                reservedBefore: $resBefore,
                reservedAfter: $resBefore,
                unitCost: (float) $inv->average_cost,
                notes: $notes ?? ('Retur suku cadang dari WO '.($wo?->wo_number ?? $lockedRes->work_order_id)),
                referenceType: StockReservation::class,
                referenceId: $lockedRes->id,
            );

            $this->auditLogger->log(
                action: 'inventory.wo_return',
                module: 'inventory',
                entity: $movement,
                newValues: ['reservation_id' => $lockedRes->id, 'qty_returned' => $qty, 'qty_after' => $qtyAfter],
                branchId: $lockedRes->branch_id,
            );

            return $movement;
        });
    }

    /**
     * ATURAN WAJIB #5: Melepas seluruh kunci reservasi aktif ketika Work Order dibatalkan (qty_on_hand tetap utuh!).
     */
    public function releaseAllWorkOrderReservations(WorkOrder $workOrder, string $reason): int
    {
        return DB::transaction(function () use ($workOrder, $reason): int {
            $reservations = StockReservation::withoutGlobalScopes()
                ->where('work_order_id', $workOrder->id)
                ->where('status', '!=', 'released')
                ->orderBy('sparepart_id')
                ->lockForUpdate()
                ->get();

            $releasedCount = 0;

            foreach ($reservations as $res) {
                $lockedQty = $res->activeLockedQty();
                if ($lockedQty <= 0) {
                    continue;
                }

                $inv = $this->ensureLockedBranchInventory($res->tenant_id, $res->branch_id, $res->sparepart_id);
                $qtyOnHand = (float) $inv->qty_on_hand;
                $resBefore = (float) $inv->qty_reserved;
                $resAfter = max(0, round($resBefore - $lockedQty, 2));

                $inv->update(['qty_reserved' => $resAfter]);

                $res->update([
                    'qty_released' => round((float) $res->qty_released + $lockedQty, 2),
                    'status' => 'released',
                    'notes' => trim(($res->notes ? $res->notes.' | ' : '').$reason),
                ]);

                $this->appendMovement(
                    inv: $inv,
                    movementType: 'reservation_release',
                    qtyChange: 0,
                    reservedChange: -$lockedQty,
                    qtyBefore: $qtyOnHand,
                    qtyAfter: $qtyOnHand,
                    reservedBefore: $resBefore,
                    reservedAfter: $resAfter,
                    unitCost: (float) $inv->average_cost,
                    notes: $reason,
                    referenceType: WorkOrder::class,
                    referenceId: $workOrder->id,
                );

                $releasedCount++;
            }

            return $releasedCount;
        });
    }

    /**
     * Penyesuaian saldo fisik hasil Stock Opname yang telah disetujui Manager.
     */
    public function applyOpnameAdjustment(
        int $tenantId,
        int $branchId,
        int $sparepartId,
        float $physicalQty,
        string $notes,
        string $referenceType,
        int $referenceId,
    ): ?StockMovement {
        $inv = $this->ensureLockedBranchInventory($tenantId, $branchId, $sparepartId);
        $sparepart = Sparepart::withoutGlobalScopes()->findOrFail($sparepartId);

        if ($physicalQty < 0) {
            throw ValidationException::withMessages([
                'physical_qty' => ['Kuantitas fisik opname tidak boleh bernilai negatif.'],
            ]);
        }

        if ($physicalQty < (float) $inv->qty_reserved) {
            throw ValidationException::withMessages([
                'physical_qty' => [
                    "Kuantitas fisik '{$sparepart->name}' ({$physicalQty}) lebih kecil dari stok yang sedang terikat reservasi aktif WO ({$inv->qty_reserved}). Lepas atau sesuaikan reservasi terlebih dahulu.",
                ],
            ]);
        }

        $qtyBefore = (float) $inv->qty_on_hand;
        $variance = round($physicalQty - $qtyBefore, 2);

        if (abs($variance) < 0.001) {
            return null;
        }

        $resBefore = (float) $inv->qty_reserved;
        $inv->update(['qty_on_hand' => round($physicalQty, 2)]);

        return $this->appendMovement(
            inv: $inv,
            movementType: 'stock_adjustment',
            qtyChange: $variance,
            reservedChange: 0,
            qtyBefore: $qtyBefore,
            qtyAfter: round($physicalQty, 2),
            reservedBefore: $resBefore,
            reservedAfter: $resBefore,
            unitCost: (float) $inv->average_cost,
            notes: $notes,
            referenceType: $referenceType,
            referenceId: $referenceId,
        );
    }

    private function appendMovement(
        BranchInventory $inv,
        string $movementType,
        float $qtyChange,
        float $reservedChange,
        float $qtyBefore,
        float $qtyAfter,
        float $reservedBefore,
        float $reservedAfter,
        float $unitCost,
        string $notes,
        ?string $referenceType,
        ?int $referenceId,
    ): StockMovement {
        $hadTenant = $this->tenantContext->hasTenant();
        if (! $hadTenant) {
            $tenant = \App\Models\Tenant::withoutGlobalScopes()->find($inv->tenant_id);
            if ($tenant) {
                $this->tenantContext->setTenant($tenant);
            }
        }

        try {
            $movNumber = $this->sequenceService->nextNumber('MOV', $inv->branch_id);
        } finally {
            if (! $hadTenant) {
                $this->tenantContext->clear();
            }
        }

        return StockMovement::withoutGlobalScopes()->create([
            'tenant_id' => $inv->tenant_id,
            'branch_id' => $inv->branch_id,
            'branch_inventory_id' => $inv->id,
            'sparepart_id' => $inv->sparepart_id,
            'movement_number' => $movNumber,
            'movement_type' => $movementType,
            'qty_change' => $qtyChange,
            'reserved_change' => $reservedChange,
            'qty_before' => $qtyBefore,
            'qty_after' => $qtyAfter,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $reservedAfter,
            'unit_cost' => $unitCost,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'performed_by' => $this->tenantContext->user()?->id,
            'notes' => $notes,
            'occurred_at' => now(),
        ]);
    }
}
