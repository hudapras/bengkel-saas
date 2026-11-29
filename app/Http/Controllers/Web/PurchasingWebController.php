<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\Sparepart;
use App\Models\Supplier;
use App\Services\Purchasing\PurchasingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchasingWebController extends Controller
{
    public function __construct(
        private readonly PurchasingService $purchasingService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $suppliers = Supplier::query()->orderBy('name')->get();
        $activeSuppliers = $suppliers->where('is_active', true);
        $spareparts = Sparepart::query()->where('is_active', true)->orderBy('name')->get();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get();

        $poQuery = PurchaseOrder::query()->with(['supplier', 'branch', 'creator']);
        if ($status = $request->query('status')) {
            $poQuery->where('status', $status);
        }
        $purchaseOrders = $poQuery->latest('id')->paginate(15)->withQueryString();

        $alertBranchId = $request->filled('alert_branch_id') ? (int) $request->query('alert_branch_id') : null;
        $lowStockAlerts = $this->purchasingService->getLowStockAlerts($alertBranchId);

        return view('purchasing.index', compact(
            'suppliers',
            'activeSuppliers',
            'spareparts',
            'branches',
            'purchaseOrders',
            'lowStockAlerts'
        ));
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.create'), 403);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:180'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ]);

        $sup = $this->purchasingService->createSupplier($validated);

        return back()->with('status', "Pemasok {$sup->name} ({$sup->code}) berhasil didaftarkan.");
    }

    public function updateSupplier(Request $request, Supplier $supplier): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.create'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $validated['is_active'] = $request->boolean('is_active');

        $updated = $this->purchasingService->updateSupplier($supplier, $validated);

        return back()->with('status', "Data pemasok {$updated->name} berhasil diperbarui.");
    }

    public function storePurchaseOrder(Request $request): RedirectResponse
    {
        $this->authorize('create', PurchaseOrder::class);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'supplier_id' => ['required', 'integer'],
            'status' => ['nullable', Rule::in(['draft', 'submitted', 'approved', 'ordered'])],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'sparepart_id' => ['required_without:items', 'nullable', 'integer'],
            'qty_ordered' => ['required_without:items', 'nullable', 'numeric', 'min:0.01'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.sparepart_id' => ['required', 'integer'],
            'items.*.qty_ordered' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $itemsPayload = $validated['items'] ?? [[
            'sparepart_id' => $validated['sparepart_id'],
            'qty_ordered' => $validated['qty_ordered'],
            'unit_cost' => $validated['unit_cost'] ?? null,
        ]];

        $po = $this->purchasingService->createPurchaseOrder([
            'branch_id' => $validated['branch_id'] ?? null,
            'supplier_id' => $validated['supplier_id'],
            'status' => $validated['status'] ?? 'ordered',
            'discount_amount' => $validated['discount_amount'] ?? 0,
            'tax_rate' => $validated['tax_rate'] ?? 11,
            'notes' => $validated['notes'] ?? null,
            'items' => $itemsPayload,
        ]);

        return redirect()->route('purchasing.show', $po)->with('status', "Purchase Order {$po->po_number} ({$po->status}) berhasil dibuat.");
    }

    public function transition(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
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

        return back()->with('status', "Status Purchase Order {$updated->po_number} diperbarui menjadi {$updated->status}.");
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $this->authorize('view', $purchaseOrder);

        $purchaseOrder->load([
            'supplier',
            'branch',
            'creator',
            'items.sparepart',
            'goodsReceipts.items.sparepart',
            'goodsReceipts.receiver',
            'goodsReceipts.attachmentFile',
        ]);

        return view('purchasing.show', compact('purchaseOrder'));
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->authorize('receive', $purchaseOrder);

        $validated = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'delivery_note_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.qty_received' => ['required', 'numeric', 'min:0'],
            'items.*.qty_damaged' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_short' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.condition_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $grn = $this->purchasingService->receiveGoods($purchaseOrder, $validated, $request->file('attachment'));

        return back()->with('status', "Penerimaan barang {$grn->grn_number} berhasil dicatat sesuai barang baik yang diterima.");
    }

    public function returnItem(Request $request, GoodsReceiptItem $goodsReceiptItem): RedirectResponse
    {
        $grn = $goodsReceiptItem->goodsReceipt()->firstOrFail();
        $po = PurchaseOrder::query()->findOrFail($grn->purchase_order_id);
        $this->authorize('receive', $po);

        $validated = $request->validate([
            'qty' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->purchasingService->returnGoodsReceiptItem($goodsReceiptItem, (float) $validated['qty'], $validated['reason']);

        return back()->with('status', 'Koreksi retur barang pembelian ke pemasok berhasil dicatat pada kartu stok.');
    }

    public function notifyLowStock(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo('purchasing.view') || $request->user()->hasPermissionTo('spareparts.view'), 403);

        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $res = $this->purchasingService->getLowStockAlerts($branchId, notifyStaff: true);

        return back()->with('status', "Pemeriksaan stok minimum selesai ({$res['total_alerts']} item kritis/menipis, {$res['notifications_created']} notifikasi internal dikirim).");
    }
}
