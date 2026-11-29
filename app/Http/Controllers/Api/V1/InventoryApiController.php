<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\BranchInventory;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
use App\Support\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class InventoryApiController extends ApiController
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Sparepart::class);
        $user = $request->user();
        $canSeeCost = $user->hasPermissionTo('spareparts.manage') || $user->isOwner() || $user->hasRole('manager');

        $query = BranchInventory::query()->with(['sparepart.category', 'branch']);

        if ($branchId = $request->query('branch_id')) {
            if (! $user->canAccessBranch((int) $branchId)) {
                abort(403, 'Anda tidak memiliki akses ke cabang tersebut.');
            }
            $query->where('branch_id', (int) $branchId);
        }

        if ($request->boolean('low_stock')) {
            $query->whereRaw('(qty_on_hand - qty_reserved) <= min_stock');
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->whereHas('sparepart', function ($sq) use ($search): void {
                $sq->where('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 20));

        $mapped = $paginator->getCollection()->map(fn (BranchInventory $inv) => [
            'id' => $inv->id,
            'uuid' => $inv->uuid,
            'branch_id' => $inv->branch_id,
            'branch_name' => $inv->branch?->name,
            'sparepart_id' => $inv->sparepart_id,
            'sku' => $inv->sparepart?->sku,
            'name' => $inv->sparepart?->name,
            'unit' => $inv->sparepart?->unit,
            'selling_price' => (float) ($inv->sparepart?->selling_price ?? 0),
            'average_cost' => $canSeeCost ? (float) $inv->average_cost : null,
            'qty_on_hand' => (float) $inv->qty_on_hand,
            'qty_reserved' => (float) $inv->qty_reserved,
            'qty_available' => $inv->availableQty(),
            'min_stock' => (float) $inv->min_stock,
            'is_low_stock' => $inv->isLowStock(),
            'rack_location' => $inv->rack_location,
        ]);

        return $this->paginated(JsonResource::collection($mapped), $paginator, 'Stok inventori cabang berhasil dimuat.');
    }

    public function updateMinStock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'rack_location' => ['nullable', 'string', 'max:60'],
        ]);

        $branchId = (int) ($validated['branch_id'] ?? $this->tenantContext->branchId());
        $this->authorize('mutateInventory', [Sparepart::class, $branchId]);

        $updated = $this->inventoryService->updateBranchMinStock(
            branchId: $branchId,
            sparepartId: (int) $validated['sparepart_id'],
            minStock: (float) $validated['min_stock'],
            rackLocation: $validated['rack_location'] ?? null,
        );

        return $this->success($updated, 'Batas stok minimum cabang berhasil diperbarui.');
    }

    public function stockIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'movement_type' => ['nullable', Rule::in(['stock_in', 'opening_balance'])],
            'rack_location' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $branchId = (int) ($validated['branch_id'] ?? $this->tenantContext->branchId());
        $this->authorize('mutateInventory', [Sparepart::class, $branchId]);

        $movement = $this->inventoryService->recordStockIn(
            branchId: $branchId,
            sparepartId: (int) $validated['sparepart_id'],
            qty: (float) $validated['qty'],
            unitCost: isset($validated['unit_cost']) ? (float) $validated['unit_cost'] : null,
            movementType: $validated['movement_type'] ?? 'stock_in',
            notes: $validated['notes'] ?? null,
            rackLocation: $validated['rack_location'] ?? null,
        );

        return $this->success([
            'movement_id' => $movement->id,
            'movement_number' => $movement->movement_number,
            'movement_type' => $movement->movement_type,
            'qty_before' => (float) $movement->qty_before,
            'qty_change' => (float) $movement->qty_change,
            'qty_after' => (float) $movement->qty_after,
        ], 'Stok masuk berhasil dicatat ke kartu stok cabang.', 201);
    }

    public function stockOut(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $branchId = (int) ($validated['branch_id'] ?? $this->tenantContext->branchId());
        $this->authorize('mutateInventory', [Sparepart::class, $branchId]);

        $movement = $this->inventoryService->recordStockOut(
            branchId: $branchId,
            sparepartId: (int) $validated['sparepart_id'],
            qty: (float) $validated['qty'],
            movementType: 'stock_out',
            notes: $validated['notes'],
        );

        return $this->success([
            'movement_id' => $movement->id,
            'movement_number' => $movement->movement_number,
            'qty_before' => (float) $movement->qty_before,
            'qty_change' => (float) $movement->qty_change,
            'qty_after' => (float) $movement->qty_after,
        ], 'Pengeluaran stok cabang berhasil dicatat.', 201);
    }

    public function movements(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Sparepart::class);
        $user = $request->user();

        $query = StockMovement::query()->with(['sparepart', 'branch', 'performer']);

        if ($branchId = $request->query('branch_id')) {
            if (! $user->canAccessBranch((int) $branchId)) {
                abort(403, 'Anda tidak memiliki akses pada cabang tersebut.');
            }
            $query->where('branch_id', (int) $branchId);
        }

        if ($sparepartId = $request->query('sparepart_id')) {
            $query->where('sparepart_id', (int) $sparepartId);
        }

        if ($type = $request->query('movement_type')) {
            $query->where('movement_type', $type);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 25));

        $mapped = $paginator->getCollection()->map(fn (StockMovement $m) => [
            'id' => $m->id,
            'movement_number' => $m->movement_number,
            'movement_type' => $m->movement_type,
            'branch_id' => $m->branch_id,
            'branch_name' => $m->branch?->name,
            'sparepart_id' => $m->sparepart_id,
            'sku' => $m->sparepart?->sku,
            'sparepart_name' => $m->sparepart?->name,
            'qty_before' => (float) $m->qty_before,
            'qty_change' => (float) $m->qty_change,
            'qty_after' => (float) $m->qty_after,
            'reserved_before' => (float) $m->reserved_before,
            'reserved_change' => (float) $m->reserved_change,
            'reserved_after' => (float) $m->reserved_after,
            'performed_by' => $m->performer?->name,
            'notes' => $m->notes,
            'occurred_at' => $m->occurred_at?->toIso8601String(),
        ]);

        return $this->paginated($mapped, $paginator, 'Kartu mutasi stok berhasil dimuat.');
    }

    public function reservationsByWorkOrder(WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        $reservations = $workOrder->stockReservations()->with(['sparepart', 'workOrderItem'])->get()->map(fn (StockReservation $r) => [
            'id' => $r->id,
            'uuid' => $r->uuid,
            'work_order_item_id' => $r->work_order_item_id,
            'sparepart_id' => $r->sparepart_id,
            'sku' => $r->sparepart?->sku,
            'sparepart_name' => $r->sparepart?->name,
            'qty_requested' => (float) $r->qty_requested,
            'qty_reserved' => (float) $r->qty_reserved,
            'qty_consumed' => (float) $r->qty_consumed,
            'qty_returned' => (float) $r->qty_returned,
            'qty_released' => (float) $r->qty_released,
            'active_locked_qty' => $r->activeLockedQty(),
            'status' => $r->status,
        ]);

        return $this->success($reservations, 'Daftar reservasi suku cadang Work Order berhasil dimuat.');
    }

    public function reserveForWorkOrder(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('mutateInventory', [Sparepart::class, $workOrder->branch_id]);

        $validated = $request->validate([
            'work_order_item_id' => ['required', 'integer'],
        ]);

        $woItem = WorkOrderItem::withoutGlobalScopes()
            ->where('work_order_id', $workOrder->id)
            ->findOrFail((int) $validated['work_order_item_id']);

        $reservation = $this->inventoryService->reserveForWorkOrderItem($workOrder, $woItem, null, false);

        return $this->success([
            'id' => $reservation?->id,
            'status' => $reservation?->status,
            'qty_reserved' => (float) ($reservation?->qty_reserved ?? 0),
        ], 'Reservasi stok suku cadang berhasil dikunci.', 201);
    }

    public function consumeForWorkOrder(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('mutateInventory', [Sparepart::class, $workOrder->branch_id]);

        $validated = $request->validate([
            'stock_reservation_id' => ['nullable', 'integer'],
            'work_order_item_id' => ['nullable', 'integer'],
            'sparepart_id' => ['required_without_all:stock_reservation_id,work_order_item_id', 'nullable', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty' => ['nullable', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $movement = $this->inventoryService->consumeForWorkOrder($workOrder, $validated);

        return $this->success([
            'movement_id' => $movement->id,
            'movement_number' => $movement->movement_number,
            'qty_change' => (float) $movement->qty_change,
            'qty_after' => (float) $movement->qty_after,
            'reserved_after' => (float) $movement->reserved_after,
        ], 'Pemakaian suku cadang pada Work Order berhasil dicatat.', 201);
    }

    public function returnFromWorkOrder(Request $request, StockReservation $reservation): JsonResponse
    {
        $this->authorize('mutateInventory', [Sparepart::class, $reservation->branch_id]);

        $validated = $request->validate([
            'qty' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $movement = $this->inventoryService->returnConsumedPart(
            reservation: $reservation,
            qty: (float) $validated['qty'],
            notes: $validated['notes'] ?? null,
        );

        return $this->success([
            'movement_id' => $movement->id,
            'movement_number' => $movement->movement_number,
            'qty_change' => (float) $movement->qty_change,
            'qty_after' => (float) $movement->qty_after,
        ], 'Pengembalian (retur) suku cadang ke gudang berhasil dicatat.', 201);
    }
}
