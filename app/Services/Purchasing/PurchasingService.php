<?php

namespace App\Services\Purchasing;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Sparepart;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkshopNotification;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\Inventory\InventoryService;
use App\Services\Notification\NotificationService;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchasingService
{
    public const VALID_PO_STATUSES = [
        'draft',
        'submitted',
        'approved',
        'ordered',
        'partially_received',
        'received',
        'cancelled',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ALLOWED_PO_TRANSITIONS = [
        'draft' => ['submitted', 'approved', 'ordered', 'cancelled'],
        'submitted' => ['approved', 'ordered', 'cancelled'],
        'approved' => ['ordered', 'cancelled'],
        'ordered' => ['cancelled'],
        'partially_received' => [],
        'received' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly InventoryService $inventoryService,
        private readonly TenantStorageService $storageService,
        private readonly NotificationService $notificationService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSupplier(array $data): Supplier
    {
        $tenantId = (int) $this->tenantContext->tenantId();

        $code = ! empty($data['code'])
            ? strtoupper(trim((string) $data['code']))
            : 'SUP-'.str_pad((string) (Supplier::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1), 3, '0', STR_PAD_LEFT);

        if (Supplier::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'code' => ["Kode pemasok '{$code}' sudah terdaftar di bengkel ini."],
            ]);
        }

        $supplier = Supplier::query()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => trim((string) $data['name']),
            'contact_person' => $data['contact_person'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'npwp' => $data['npwp'] ?? null,
            'address' => $data['address'] ?? null,
            'payment_term_days' => isset($data['payment_term_days']) && $data['payment_term_days'] !== '' ? (int) $data['payment_term_days'] : 30,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->auditLogger->log(
            action: 'supplier.created',
            module: 'purchasing',
            entity: $supplier,
            newValues: ['code' => $supplier->code, 'name' => $supplier->name, 'is_active' => $supplier->is_active],
        );

        return $supplier;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSupplier(Supplier $supplier, array $data): Supplier
    {
        $old = $supplier->only(['name', 'contact_person', 'phone', 'email', 'address', 'payment_term_days', 'is_active', 'notes']);

        $supplier->update([
            'name' => isset($data['name']) ? trim((string) $data['name']) : $supplier->name,
            'contact_person' => array_key_exists('contact_person', $data) ? $data['contact_person'] : $supplier->contact_person,
            'phone' => array_key_exists('phone', $data) ? $data['phone'] : $supplier->phone,
            'email' => array_key_exists('email', $data) ? $data['email'] : $supplier->email,
            'npwp' => array_key_exists('npwp', $data) ? $data['npwp'] : $supplier->npwp,
            'address' => array_key_exists('address', $data) ? $data['address'] : $supplier->address,
            'payment_term_days' => isset($data['payment_term_days']) && $data['payment_term_days'] !== '' ? (int) $data['payment_term_days'] : $supplier->payment_term_days,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $supplier->is_active,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $supplier->notes,
        ]);

        $this->auditLogger->log(
            action: 'supplier.updated',
            module: 'purchasing',
            entity: $supplier,
            oldValues: $old,
            newValues: $supplier->only(['name', 'contact_person', 'phone', 'email', 'address', 'payment_term_days', 'is_active', 'notes']),
        );

        return $supplier->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function getSupplierWithHistory(Supplier $supplier): array
    {
        $orders = PurchaseOrder::withoutGlobalScopes()
            ->with(['branch', 'items', 'goodsReceipts'])
            ->where('tenant_id', $supplier->tenant_id)
            ->where('supplier_id', $supplier->id)
            ->latest('id')
            ->get();

        return [
            'supplier' => $supplier,
            'summary' => [
                'total_orders' => $orders->count(),
                'total_committed_value' => round((float) $orders->whereNotIn('status', ['draft', 'cancelled'])->sum('grand_total'), 2),
                'completed_orders' => $orders->where('status', 'received')->count(),
            ],
            'purchase_orders' => $orders,
        ];
    }

    /**
     * Membuat Purchase Order baru (PO saja TIDAK menambah stok gudang).
     *
     * @param  array<string, mixed>  $data
     */
    public function createPurchaseOrder(array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($data): PurchaseOrder {
            $tenantId = (int) $this->tenantContext->tenantId();
            $actor = $this->tenantContext->user();
            $branchId = (int) ($data['branch_id'] ?? $this->tenantContext->branchId());

            $branch = Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->findOrFail($branchId);
            if ($actor && ! $actor->canAccessBranch($branch)) {
                throw new AuthorizationException('Anda tidak memiliki izin membuat Purchase Order untuk cabang tersebut.');
            }

            $supplier = Supplier::withoutGlobalScopes()->where('tenant_id', $tenantId)->findOrFail((int) $data['supplier_id']);
            if (! $supplier->is_active) {
                throw ValidationException::withMessages([
                    'supplier_id' => ["Pemasok '{$supplier->name}' sedang nonaktif dan tidak dapat menerima pesanan baru."],
                ]);
            }

            $initialStatus = (string) ($data['status'] ?? 'ordered');
            if (! in_array($initialStatus, ['draft', 'submitted', 'approved', 'ordered'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Status awal Purchase Order harus berupa draft, submitted, approved, atau ordered.'],
                ]);
            }

            $items = $data['items'] ?? [];
            if (! is_array($items) || $items === []) {
                throw ValidationException::withMessages([
                    'items' => ['Purchase Order wajib memuat minimal satu item suku cadang.'],
                ]);
            }

            $subtotal = 0.0;
            $preparedItems = [];

            foreach ($items as $rawItem) {
                $sparepart = Sparepart::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->findOrFail((int) $rawItem['sparepart_id']);

                $qty = round((float) $rawItem['qty_ordered'], 2);
                $unitCost = isset($rawItem['unit_cost']) && $rawItem['unit_cost'] !== ''
                    ? max(0.0, round((float) $rawItem['unit_cost'], 2))
                    : (float) $sparepart->cost_price;

                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        'qty_ordered' => ['Kuantitas pemesanan harus lebih besar dari nol.'],
                    ]);
                }

                $lineTotal = round($qty * $unitCost, 2);
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'sparepart' => $sparepart,
                    'qty_ordered' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $lineTotal,
                ];
            }

            $discount = max(0.0, round((float) ($data['discount_amount'] ?? 0), 2));
            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => ['Diskon Purchase Order tidak boleh melebihi subtotal barang.'],
                ]);
            }

            $taxRate = max(0.0, round((float) ($data['tax_rate'] ?? 0), 2));
            $netSubtotal = round($subtotal - $discount, 2);
            $taxAmount = round($netSubtotal * ($taxRate / 100), 2);
            $grandTotal = round($netSubtotal + $taxAmount, 2);

            $now = now();
            $isApprovedOrOrdered = in_array($initialStatus, ['approved', 'ordered'], true);

            $po = PurchaseOrder::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'po_number' => $this->sequenceService->nextNumber('PO', $branch->id),
                'status' => $initialStatus,
                'order_date' => $data['order_date'] ?? $now->toDateString(),
                'expected_date' => $data['expected_date'] ?? null,
                'subtotal' => round($subtotal, 2),
                'discount_amount' => $discount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'approved_by' => $isApprovedOrOrdered ? $actor->id : null,
                'submitted_at' => in_array($initialStatus, ['submitted', 'approved', 'ordered'], true) ? $now : null,
                'approved_at' => $isApprovedOrOrdered ? $now : null,
                'ordered_at' => $initialStatus === 'ordered' ? $now : null,
            ]);

            foreach ($preparedItems as $prep) {
                PurchaseOrderItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'purchase_order_id' => $po->id,
                    'sparepart_id' => $prep['sparepart']->id,
                    'item_code_snapshot' => $prep['sparepart']->sku,
                    'item_name_snapshot' => $prep['sparepart']->name,
                    'qty_ordered' => $prep['qty_ordered'],
                    'qty_received' => 0,
                    'unit_cost' => $prep['unit_cost'],
                    'subtotal' => $prep['subtotal'],
                ]);
            }

            $this->auditLogger->log(
                action: 'purchase_order.created',
                module: 'purchasing',
                entity: $po,
                newValues: [
                    'po_number' => $po->po_number,
                    'status' => $po->status,
                    'supplier' => $supplier->name,
                    'grand_total' => $po->grand_total,
                ],
                branchId: $branch->id,
            );

            return $po->load(['supplier', 'branch', 'items']);
        });
    }

    /**
     * Transisi status Purchase Order (draft -> submitted -> approved -> ordered | cancelled).
     */
    public function transitionPurchaseOrder(PurchaseOrder $purchaseOrder, string $targetStatus, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $targetStatus, $reason): PurchaseOrder {
            $locked = PurchaseOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $current = $locked->status;

            $allowed = self::ALLOWED_PO_TRANSITIONS[$current] ?? [];
            if (! in_array($targetStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => ["Perubahan status Purchase Order dari '{$current}' menjadi '{$targetStatus}' tidak diizinkan."],
                ]);
            }

            if ($targetStatus === 'cancelled' && ($reason === null || trim($reason) === '')) {
                throw ValidationException::withMessages([
                    'reason' => ['Pembatalan Purchase Order wajib menyertakan alasan pembatalan.'],
                ]);
            }

            $actor = $this->tenantContext->user();
            $now = now();
            $updates = ['status' => $targetStatus];

            if ($targetStatus === 'submitted') {
                $updates['submitted_at'] = $locked->submitted_at ?? $now;
            } elseif ($targetStatus === 'approved') {
                $updates['submitted_at'] = $locked->submitted_at ?? $now;
                $updates['approved_by'] = $actor?->id;
                $updates['approved_at'] = $now;
            } elseif ($targetStatus === 'ordered') {
                $updates['submitted_at'] = $locked->submitted_at ?? $now;
                $updates['approved_by'] = $locked->approved_by ?? $actor?->id;
                $updates['approved_at'] = $locked->approved_at ?? $now;
                $updates['ordered_at'] = $now;
            } elseif ($targetStatus === 'cancelled') {
                $updates['cancelled_reason'] = trim((string) $reason);
            }

            $locked->update($updates);

            $this->auditLogger->log(
                action: 'purchase_order.status_changed',
                module: 'purchasing',
                entity: $locked,
                oldValues: ['status' => $current],
                newValues: ['status' => $targetStatus, 'reason' => $reason],
                branchId: $locked->branch_id,
            );

            return $locked->fresh(['supplier', 'branch', 'items', 'goodsReceipts']);
        });
    }

    /**
     * Mencatat Penerimaan Barang / Goods Receipt Note (GRN) penuh maupun sebagian secara idempoten,
     * hanya menambah stok sebesar barang baik yang benar-benar diterima (qty_received),
     * mencatat barang rusak/kurang (qty_damaged / qty_short), serta mendukung lampiran dokumen/foto.
     *
     * @param  array<string, mixed>  $data
     */
    public function receiveGoods(PurchaseOrder $purchaseOrder, array $data, ?UploadedFile $attachment = null): GoodsReceipt
    {
        return DB::transaction(function () use ($purchaseOrder, $data, $attachment): GoodsReceipt {
            $lockedPo = PurchaseOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($purchaseOrder->id);

            $idempotencyKey = ! empty($data['idempotency_key'])
                ? trim((string) $data['idempotency_key'])
                : ('GRN-'.$lockedPo->uuid.'-'.Str::uuid7());

            $existingGrn = GoodsReceipt::withoutGlobalScopes()
                ->where('tenant_id', $lockedPo->tenant_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingGrn) {
                if ((int) $existingGrn->purchase_order_id !== (int) $lockedPo->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency-Key penerimaan barang sudah digunakan pada Purchase Order lain.'],
                    ]);
                }

                return $existingGrn->load(['items.sparepart', 'purchaseOrder', 'supplier', 'attachmentFile']);
            }

            if (! in_array($lockedPo->status, ['approved', 'ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages([
                    'purchase_order' => ['Penerimaan barang hanya dapat dilakukan pada PO berstatus Disetujui (Approved), Dikirim/Dipesan (Ordered), atau Diterima Sebagian.'],
                ]);
            }

            $rawItems = $data['items'] ?? [];
            if (! is_array($rawItems) || $rawItems === []) {
                throw ValidationException::withMessages([
                    'items' => ['Daftar item penerimaan barang (GRN) tidak boleh kosong.'],
                ]);
            }

            $actor = $this->tenantContext->user();
            $attachmentFileId = null;
            if ($attachment instanceof UploadedFile) {
                $stored = $this->storageService->storeUploadedFile($attachment, 'grn_attachments');
                $attachmentFileId = $stored->id;
            }

            $grn = GoodsReceipt::withoutGlobalScopes()->create([
                'tenant_id' => $lockedPo->tenant_id,
                'branch_id' => $lockedPo->branch_id,
                'purchase_order_id' => $lockedPo->id,
                'supplier_id' => $lockedPo->supplier_id,
                'grn_number' => $this->sequenceService->nextNumber('GRN', $lockedPo->branch_id),
                'idempotency_key' => $idempotencyKey,
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'received_date' => $data['received_date'] ?? now()->toDateString(),
                'received_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
                'attachment_tenant_file_id' => $attachmentFileId,
            ]);

            $processedLineCount = 0;

            foreach ($rawItems as $line) {
                $qtyAccepted = max(0.0, round((float) ($line['qty_received'] ?? 0), 2));
                $qtyDamaged = max(0.0, round((float) ($line['qty_damaged'] ?? 0), 2));
                $qtyShort = max(0.0, round((float) ($line['qty_short'] ?? 0), 2));

                if ($qtyAccepted <= 0 && $qtyDamaged <= 0 && $qtyShort <= 0) {
                    continue;
                }

                $poItem = PurchaseOrderItem::withoutGlobalScopes()
                    ->where('purchase_order_id', $lockedPo->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $line['purchase_order_item_id']);

                $remaining = $poItem->remainingQty();
                if ($qtyAccepted > $remaining) {
                    throw ValidationException::withMessages([
                        'qty_received' => ["Kuantitas barang baik diterima ({$qtyAccepted}) untuk {$poItem->item_name_snapshot} melebihi sisa pesanan PO ({$remaining})."],
                    ]);
                }

                $unitCost = isset($line['unit_cost']) && $line['unit_cost'] !== ''
                    ? max(0.0, round((float) $line['unit_cost'], 2))
                    : (float) $poItem->unit_cost;

                $movement = null;
                // ATURAN PENTING 3.3 #1: Stok HANYA bertambah sebesar barang baik yang benar-benar diterima!
                if ($qtyAccepted > 0) {
                    $movement = $this->inventoryService->recordStockIn(
                        branchId: $lockedPo->branch_id,
                        sparepartId: $poItem->sparepart_id,
                        qty: $qtyAccepted,
                        unitCost: $unitCost,
                        movementType: 'purchase_receipt',
                        notes: "Penerimaan pembelian {$grn->grn_number} (PO {$lockedPo->po_number})",
                        referenceType: GoodsReceipt::class,
                        referenceId: $grn->id,
                    );

                    Sparepart::withoutGlobalScopes()
                        ->whereKey($poItem->sparepart_id)
                        ->update(['cost_price' => $unitCost]);

                    $poItem->update([
                        'qty_received' => round((float) $poItem->qty_received + $qtyAccepted, 2),
                    ]);
                }

                GoodsReceiptItem::withoutGlobalScopes()->create([
                    'tenant_id' => $lockedPo->tenant_id,
                    'goods_receipt_id' => $grn->id,
                    'purchase_order_item_id' => $poItem->id,
                    'sparepart_id' => $poItem->sparepart_id,
                    'qty_received' => $qtyAccepted,
                    'qty_damaged' => $qtyDamaged,
                    'qty_short' => $qtyShort,
                    'qty_returned_to_supplier' => 0,
                    'unit_cost' => $unitCost,
                    'stock_movement_id' => $movement?->id,
                    'notes' => $line['notes'] ?? null,
                    'condition_notes' => $line['condition_notes'] ?? null,
                ]);

                $processedLineCount++;
            }

            if ($processedLineCount === 0) {
                throw ValidationException::withMessages([
                    'items' => ['Minimal satu item harus memiliki catatan jumlah diterima, rusak, atau kurang lebih besar dari nol.'],
                ]);
            }

            $freshItems = PurchaseOrderItem::withoutGlobalScopes()
                ->where('purchase_order_id', $lockedPo->id)
                ->get();

            $anyReceived = $freshItems->contains(fn (PurchaseOrderItem $it) => (float) $it->qty_received > 0);
            $allCompleted = $freshItems->every(fn (PurchaseOrderItem $it) => $it->remainingQty() <= 0.0);

            $newPoStatus = $allCompleted
                ? 'received'
                : ($anyReceived ? 'partially_received' : ($lockedPo->status === 'approved' ? 'ordered' : $lockedPo->status));

            $lockedPo->update(['status' => $newPoStatus]);

            $this->auditLogger->log(
                action: 'goods_receipt.recorded',
                module: 'purchasing',
                entity: $grn,
                newValues: [
                    'grn_number' => $grn->grn_number,
                    'po_number' => $lockedPo->po_number,
                    'po_status' => $lockedPo->status,
                ],
                branchId: $lockedPo->branch_id,
            );

            return $grn->load(['items.sparepart', 'purchaseOrder', 'supplier', 'attachmentFile']);
        });
    }

    /**
     * Mekanisme koreksi resmi (Retur Pembelian ke Pemasok) tanpa memanipulasi/menghapus baris GRN historis.
     */
    public function returnGoodsReceiptItem(GoodsReceiptItem $grnItem, float $qtyToReturn, string $reason): GoodsReceiptItem
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['Koreksi retur pembelian ke pemasok wajib menyertakan alasan yang jelas.'],
            ]);
        }

        return DB::transaction(function () use ($grnItem, $qtyToReturn, $reason): GoodsReceiptItem {
            $lockedItem = GoodsReceiptItem::withoutGlobalScopes()->lockForUpdate()->findOrFail($grnItem->id);
            $grn = GoodsReceipt::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedItem->goods_receipt_id);
            $po = PurchaseOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($grn->purchase_order_id);
            $poItem = PurchaseOrderItem::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedItem->purchase_order_item_id);

            $maxReturnable = max(0.0, round((float) $lockedItem->qty_received - (float) $lockedItem->qty_returned_to_supplier, 2));
            $qty = round($qtyToReturn, 2);

            if ($qty <= 0 || $qty > $maxReturnable) {
                throw ValidationException::withMessages([
                    'qty' => ["Jumlah koreksi/retur tidak valid (maksimal dapat dikembalikan dari GRN ini: {$maxReturnable})."],
                ]);
            }

            $this->inventoryService->recordStockOut(
                branchId: $grn->branch_id,
                sparepartId: $lockedItem->sparepart_id,
                qty: $qty,
                movementType: 'purchase_return',
                notes: "Retur pembelian dari {$grn->grn_number} (PO {$po->po_number}): ".trim($reason),
                referenceType: GoodsReceipt::class,
                referenceId: $grn->id,
            );

            $lockedItem->update([
                'qty_returned_to_supplier' => round((float) $lockedItem->qty_returned_to_supplier + $qty, 2),
                'condition_notes' => trim(($lockedItem->condition_notes ? $lockedItem->condition_notes.' | ' : '').'Retur: '.$reason),
            ]);

            $poItem->update([
                'qty_received' => max(0.0, round((float) $poItem->qty_received - $qty, 2)),
            ]);

            $freshPoItems = PurchaseOrderItem::withoutGlobalScopes()->where('purchase_order_id', $po->id)->get();
            $anyLeftReceived = $freshPoItems->contains(fn (PurchaseOrderItem $it) => (float) $it->qty_received > 0);
            $allDone = $freshPoItems->every(fn (PurchaseOrderItem $it) => $it->remainingQty() <= 0.0);

            $po->update([
                'status' => $allDone ? 'received' : ($anyLeftReceived ? 'partially_received' : 'ordered'),
            ]);

            $this->auditLogger->log(
                action: 'goods_receipt.returned_to_supplier',
                module: 'purchasing',
                entity: $grn,
                newValues: [
                    'grn_number' => $grn->grn_number,
                    'sparepart_id' => $lockedItem->sparepart_id,
                    'qty_returned' => $qty,
                    'reason' => trim($reason),
                ],
                branchId: $grn->branch_id,
            );

            return $lockedItem->fresh(['sparepart', 'goodsReceipt']);
        });
    }

    /**
     * Daftar peringatan stok di bawah minimum (Minimum Stock Alert) berfilter cabang,
     * lengkap dengan tautan pembuatan PO (tanpa membuat PO otomatis tanpa persetujuan pengguna!).
     *
     * @return array<string, mixed>
     */
    public function getLowStockAlerts(?int $branchId = null, bool $notifyStaff = false): array
    {
        $tenantId = (int) $this->tenantContext->tenantId();
        $user = $this->tenantContext->user();

        $allowedBranches = null;
        if ($user && ! $user->isOwner()) {
            $allowedBranches = $this->tenantContext->allowedBranchIds();
        }

        if ($branchId !== null && $allowedBranches !== null && ! in_array($branchId, $allowedBranches, true)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses memantau stok minimum cabang tersebut.');
        }

        $query = BranchInventory::withoutGlobalScopes()
            ->with(['branch', 'sparepart'])
            ->where('tenant_id', $tenantId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($allowedBranches !== null, fn ($q) => $q->whereIn('branch_id', $allowedBranches))
            ->whereHas('sparepart', fn ($sq) => $sq->withoutGlobalScopes()->where('is_active', true))
            ->whereRaw('(qty_on_hand - qty_reserved) <= min_stock')
            ->orderByRaw('(qty_on_hand - qty_reserved) ASC');

        $rows = $query->get();
        $items = [];
        $notificationsCreated = 0;

        foreach ($rows as $inv) {
            $available = round((float) $inv->qty_on_hand - (float) $inv->qty_reserved, 2);
            $minStock = round((float) $inv->min_stock, 2);
            $shortage = max(1.0, round($minStock - $available + max(2.0, ceil($minStock * 0.5)), 2));
            $severity = $available <= 0 ? 'critical' : 'warning';

            $items[] = [
                'branch_inventory_id' => $inv->id,
                'branch_id' => $inv->branch_id,
                'branch_code' => $inv->branch?->branch_code ?? '-',
                'branch_name' => $inv->branch?->name ?? '-',
                'sparepart_id' => $inv->sparepart_id,
                'sku' => $inv->sparepart?->sku ?? '-',
                'sparepart_name' => $inv->sparepart?->name ?? '-',
                'unit' => $inv->sparepart?->unit ?? 'pcs',
                'qty_on_hand' => (float) $inv->qty_on_hand,
                'qty_reserved' => (float) $inv->qty_reserved,
                'qty_available' => $available,
                'min_stock' => $minStock,
                'suggested_order_qty' => $shortage,
                'severity' => $severity,
                'severity_label' => $severity === 'critical' ? 'KRITIS (HABIS)' : 'DI BAWAH MINIMUM',
                'create_po_url' => route('purchasing.index', [
                    'branch_id' => $inv->branch_id,
                    'sparepart_id' => $inv->sparepart_id,
                    'suggested_qty' => $shortage,
                ]),
            ];

            if ($notifyStaff) {
                $today = now()->toDateString();
                $title = "Peringatan Stok Minimum: {$inv->sparepart?->sku} ({$inv->branch?->branch_code})";
                $alreadySentToday = WorkshopNotification::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $inv->branch_id)
                    ->where('event_type', 'minimum_stock_alert')
                    ->where('title', $title)
                    ->whereDate('created_at', $today)
                    ->exists();

                if (! $alreadySentToday) {
                    $warehouseRecipients = User::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('status', 'active')
                        ->whereHas('roles', fn ($rq) => $rq->whereIn('slug', ['warehouse', 'manager', 'owner']))
                        ->get()
                        ->filter(fn (User $u) => $u->canAccessBranch($inv->branch_id));

                    foreach ($warehouseRecipients as $recipient) {
                        $this->notificationService->createNotification([
                            'tenant_id' => $tenantId,
                            'branch_id' => $inv->branch_id,
                            'recipient_user_id' => $recipient->id,
                            'event_type' => 'minimum_stock_alert',
                            'channel' => 'in_app',
                            'title' => $title,
                            'message' => "Stok bebas {$inv->sparepart?->name} ({$inv->sparepart?->sku}) di {$inv->branch?->name} tersisa {$available} {$inv->sparepart?->unit} (batas minimum: {$minStock}). Tinjau dan buat Purchase Order bila diperlukan.",
                        ]);
                        $notificationsCreated++;
                    }
                }
            }
        }

        return [
            'total_alerts' => count($items),
            'critical_count' => count(array_filter($items, fn ($i) => $i['severity'] === 'critical')),
            'notifications_created' => $notificationsCreated,
            'items' => $items,
        ];
    }
}
