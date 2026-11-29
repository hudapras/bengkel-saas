<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Purchasing\PurchasingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class PurchasingApiController extends ApiController
{
    public function __construct(
        private readonly PurchasingService $purchasingService,
    ) {}

    public function suppliers(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.view'), 403);

        $query = Supplier::query()->orderBy('name');
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $items = $query->paginate((int) $request->query('per_page', 25));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar pemasok berhasil dimuat.');
    }

    public function showSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.view'), 403);

        return $this->success(
            $this->purchasingService->getSupplierWithHistory($supplier),
            'Detail dan riwayat transaksi pemasok berhasil dimuat.'
        );
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.create'), 403);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:180'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $supplier = $this->purchasingService->createSupplier($validated);

        return $this->success($supplier, 'Pemasok berhasil didaftarkan.', 201);
    }

    public function updateSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.create'), 403);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->purchasingService->updateSupplier($supplier, $validated);

        return $this->success($updated, 'Data pemasok berhasil diperbarui.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $query = PurchaseOrder::query()->with(['supplier', 'branch']);
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $items = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar Purchase Order berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PurchaseOrder::class);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'supplier_id' => ['required', 'integer'],
            'status' => ['nullable', Rule::in(['draft', 'submitted', 'approved', 'ordered'])],
            'order_date' => ['nullable', 'date'],
            'expected_date' => ['nullable', 'date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sparepart_id' => ['required', 'integer'],
            'items.*.qty_ordered' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $po = $this->purchasingService->createPurchaseOrder($validated);

        return $this->success($po, 'Purchase Order berhasil diterbitkan.', 201);
    }

    public function transition(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('create', PurchaseOrder::class);
        abort_unless($request->user()->canAccessBranch($purchaseOrder->branch_id), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['submitted', 'approved', 'ordered', 'cancelled'])],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->purchasingService->transitionPurchaseOrder(
            $purchaseOrder,
            $validated['status'],
            $validated['reason'] ?? null
        );

        return $this->success($updated, "Status Purchase Order berhasil diperbarui menjadi {$updated->status}.");
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('view', $purchaseOrder);

        $purchaseOrder->load(['supplier', 'branch', 'items.sparepart', 'goodsReceipts.items', 'goodsReceipts.receiver', 'goodsReceipts.attachmentFile']);

        return $this->success($purchaseOrder, 'Detail Purchase Order berhasil dimuat.');
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('receive', $purchaseOrder);

        $validated = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'delivery_note_number' => ['nullable', 'string', 'max:80'],
            'received_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.qty_received' => ['required', 'numeric', 'min:0'],
            'items.*.qty_damaged' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_short' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.condition_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($headerKey = $request->header('Idempotency-Key')) {
            $validated['idempotency_key'] = $headerKey;
        }

        $grn = $this->purchasingService->receiveGoods($purchaseOrder, $validated, $request->file('attachment'));

        return $this->success($grn, 'Penerimaan barang (GRN) berhasil dicatat dan stok cabang telah diperbarui.', 201);
    }

    public function returnItem(Request $request, GoodsReceiptItem $goodsReceiptItem): JsonResponse
    {
        $grn = $goodsReceiptItem->goodsReceipt()->firstOrFail();
        $po = PurchaseOrder::query()->findOrFail($grn->purchase_order_id);
        $this->authorize('receive', $po);

        $validated = $request->validate([
            'qty' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->purchasingService->returnGoodsReceiptItem(
            $goodsReceiptItem,
            (float) $validated['qty'],
            $validated['reason']
        );

        return $this->success($updated, 'Koreksi retur pembelian ke pemasok berhasil dicatat.');
    }

    public function lowStockAlerts(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->hasPermissionTo('purchasing.view') || $request->user()->hasPermissionTo('spareparts.view'),
            403
        );

        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $notify = $request->boolean('notify_staff');

        return $this->success(
            $this->purchasingService->getLowStockAlerts($branchId, $notify),
            'Daftar peringatan stok minimum berhasil dimuat.'
        );
    }
}
