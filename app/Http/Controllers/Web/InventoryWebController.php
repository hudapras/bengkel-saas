<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Sparepart;
use App\Models\SparepartCategory;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockReservation;
use App\Models\StockTransfer;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\StockOpnameService;
use App\Services\Inventory\StockTransferService;
use App\Services\WorkOrder\WorkOrderService;
use App\Support\TenantContext;
use App\Support\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryWebController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly StockOpnameService $opnameService,
        private readonly StockTransferService $transferService,
        private readonly WorkOrderService $workOrderService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Sparepart::class);
        $user = $request->user();
        $activeBranch = $this->tenantContext->branch();

        $categories = SparepartCategory::query()->orderBy('name')->get();
        $spareparts = Sparepart::query()->with('category')->where('is_active', true)->orderBy('name')->get();
        $allBranches = Branch::query()->where('status', 'active')->orderBy('name')->get();

        $invQuery = BranchInventory::query()->with(['sparepart.category', 'branch']);
        if ($activeBranch && ! $request->boolean('all_branches')) {
            $invQuery->where('branch_id', $activeBranch->id);
        }
        if ($search = trim((string) $request->query('q', ''))) {
            $invQuery->whereHas('sparepart', function ($sq) use ($search): void {
                $sq->where('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }
        if ($request->boolean('low_stock')) {
            $invQuery->whereRaw('(qty_on_hand - qty_reserved) <= min_stock');
        }
        $inventories = $invQuery->latest('id')->paginate(15)->withQueryString();

        $movements = StockMovement::query()
            ->with(['sparepart', 'branch', 'performer'])
            ->when($activeBranch && ! $request->boolean('all_branches'), fn ($q) => $q->where('branch_id', $activeBranch->id))
            ->latest('id')
            ->limit(25)
            ->get();

        $opnames = StockOpname::query()
            ->with(['branch', 'counter', 'approver', 'items.sparepart'])
            ->latest('id')
            ->limit(15)
            ->get();

        $transfersQuery = StockTransfer::query()->with(['fromBranch', 'toBranch', 'dispatcher', 'receiver', 'items.sparepart']);
        if (! $user->isOwner()) {
            $allowed = $this->tenantContext->allowedBranchIds();
            $transfersQuery->where(fn ($q) => $q->whereIn('from_branch_id', $allowed)->orWhereIn('to_branch_id', $allowed));
        }
        $transfers = $transfersQuery->latest('id')->limit(15)->get();

        $summary = [
            'total_sku' => Sparepart::query()->count(),
            'low_stock_count' => BranchInventory::query()->whereRaw('(qty_on_hand - qty_reserved) <= min_stock')->count(),
            'active_reservations' => StockReservation::query()->whereIn('status', ['reserved', 'partial_shortage', 'partially_consumed'])->count(),
            'in_transit_transfers' => (clone $transfersQuery)->where('status', 'in_transit')->count(),
        ];

        return view('inventory.index', compact(
            'activeBranch',
            'allBranches',
            'categories',
            'spareparts',
            'inventories',
            'movements',
            'opnames',
            'transfers',
            'summary'
        ));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->authorize('manage', Sparepart::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', TenantRule::unique('sparepart_categories', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $this->inventoryService->createCategory($validated);

        return back()->with('status', 'Kategori suku cadang berhasil ditambahkan.');
    }

    public function storeSparepart(Request $request): RedirectResponse
    {
        $this->authorize('manage', Sparepart::class);

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', TenantRule::exists('sparepart_categories', 'id')],
            'sku' => ['required', 'string', 'max:60', TenantRule::unique('spareparts', 'sku')],
            'barcode' => ['nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:80'],
            'unit' => ['required', 'string', 'max:30'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'default_min_stock' => ['nullable', 'numeric', 'min:0'],
            'qty' => ['nullable', 'numeric', 'min:0'],
        ]);

        $validated['initial_qty'] = $validated['qty'] ?? 0;
        $validated['branch_id'] = $this->tenantContext->branchId();

        $part = $this->inventoryService->createSparepart($validated);

        return back()->with('status', "Master suku cadang {$part->sku} — {$part->name} berhasil disimpan.");
    }

    public function stockIn(Request $request): RedirectResponse
    {
        $branchId = (int) ($request->input('branch_id') ?: $this->tenantContext->branchId());
        $this->authorize('mutateInventory', [Sparepart::class, $branchId]);

        $validated = $request->validate([
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'movement_type' => ['nullable', Rule::in(['stock_in', 'opening_balance'])],
            'rack_location' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->inventoryService->recordStockIn(
            branchId: $branchId,
            sparepartId: (int) $validated['sparepart_id'],
            qty: (float) $validated['qty'],
            unitCost: isset($validated['unit_cost']) ? (float) $validated['unit_cost'] : null,
            movementType: $validated['movement_type'] ?? 'stock_in',
            notes: $validated['notes'] ?? null,
            rackLocation: $validated['rack_location'] ?? null,
        );

        return back()->with('status', 'Stok masuk berhasil dicatat ke gudang cabang.');
    }

    public function updateMinStock(Request $request): RedirectResponse
    {
        $branchId = (int) ($request->input('branch_id') ?: $this->tenantContext->branchId());
        $this->authorize('mutateInventory', [Sparepart::class, $branchId]);

        $validated = $request->validate([
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'rack_location' => ['nullable', 'string', 'max:60'],
        ]);

        $this->inventoryService->updateBranchMinStock(
            branchId: $branchId,
            sparepartId: (int) $validated['sparepart_id'],
            minStock: (float) $validated['min_stock'],
            rackLocation: $validated['rack_location'] ?? null,
        );

        return back()->with('status', 'Pengaturan stok minimum cabang berhasil diperbarui.');
    }

    public function stockOut(Request $request): RedirectResponse
    {
        $branchId = (int) ($request->input('branch_id') ?: $this->tenantContext->branchId());
        $this->authorize('mutateInventory', [Sparepart::class, $branchId]);

        $validated = $request->validate([
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $this->inventoryService->recordStockOut(
            branchId: $branchId,
            sparepartId: (int) $validated['sparepart_id'],
            qty: (float) $validated['qty'],
            movementType: 'stock_out',
            notes: $validated['notes'],
        );

        return back()->with('status', 'Pengeluaran stok cabang berhasil dicatat.');
    }

    public function storeOpname(Request $request): RedirectResponse
    {
        $branchId = (int) ($request->input('branch_id') ?: $this->tenantContext->branchId());
        $this->authorize('create', [StockOpname::class, $branchId]);

        $validated = $request->validate([
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'physical_qty' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $opname = $this->opnameService->createOpname([
            'branch_id' => $branchId,
            'notes' => $validated['notes'] ?? null,
            'items' => [[
                'sparepart_id' => (int) $validated['sparepart_id'],
                'physical_qty' => (float) $validated['physical_qty'],
                'notes' => $validated['notes'] ?? null,
            ]],
        ]);

        return redirect()
            ->route('inventory.index', ['tab' => 'opname'])
            ->with('status', "Dokumen Stock Opname {$opname->opname_number} dibuat dan menunggu persetujuan Manager/Owner.");
    }

    public function decideOpname(Request $request, StockOpname $opname): RedirectResponse
    {
        $this->authorize('approve', $opname);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->opnameService->decideOpname($opname, $validated['decision'], $validated['notes'] ?? null);

        return redirect()
            ->route('inventory.index', ['tab' => 'opname'])
            ->with('status', $updated->status === 'approved'
                ? "Stock Opname {$updated->opname_number} disetujui dan stok cabang telah disesuaikan."
                : "Stock Opname {$updated->opname_number} telah ditolak.");
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $fromBranchId = (int) ($request->input('from_branch_id') ?: $this->tenantContext->branchId());
        $this->authorize('dispatchFrom', [StockTransfer::class, $fromBranchId]);

        $validated = $request->validate([
            'to_branch_id' => ['required', 'integer', TenantRule::exists('branches', 'id')],
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty_dispatched' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $trf = $this->transferService->createAndDispatch([
            'from_branch_id' => $fromBranchId,
            'to_branch_id' => (int) $validated['to_branch_id'],
            'notes' => $validated['notes'] ?? null,
            'items' => [[
                'sparepart_id' => (int) $validated['sparepart_id'],
                'qty' => (float) $validated['qty_dispatched'],
            ]],
        ]);

        return redirect()
            ->route('inventory.index', ['tab' => 'transfers'])
            ->with('status', "Transfer stok {$trf->transfer_number} telah dikirim (Dalam Perjalanan) dan menunggu konfirmasi cabang tujuan.");
    }

    public function receiveTransfer(Request $request, StockTransfer $transfer): RedirectResponse
    {
        $this->authorize('receiveInto', $transfer);

        $validated = $request->validate([
            'receive_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $received = $this->transferService->confirmReceipt($transfer, $validated['receive_notes'] ?? null);

        return redirect()
            ->route('inventory.index', ['tab' => 'transfers'])
            ->with('status', "Penerimaan transfer {$received->transfer_number} berhasil dikonfirmasi dan stok cabang tujuan telah bertambah.");
    }

    public function addSparepartToWorkOrder(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('update', $workOrder);

        $validated = $request->validate([
            'sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'qty' => ['required', 'numeric', 'min:0.01'],
        ]);

        $this->workOrderService->addItem($workOrder, [
            'item_type' => 'sparepart',
            'sparepart_id' => (int) $validated['sparepart_id'],
            'qty' => (float) $validated['qty'],
        ]);

        return redirect()
            ->route('work-orders.show', [$workOrder, 'tab' => 'sparepart'])
            ->with('status', 'Suku cadang berhasil ditambahkan ke Work Order (terbitkan/revisi estimasi agar stok otomatis direservasi saat disetujui).');
    }

    public function consumeOnWorkOrder(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('mutateInventory', [Sparepart::class, $workOrder->branch_id]);

        $validated = $request->validate([
            'stock_reservation_id' => ['required', 'integer'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->inventoryService->consumeForWorkOrder($workOrder, $validated);

        return redirect()
            ->route('work-orders.show', [$workOrder, 'tab' => 'sparepart'])
            ->with('status', 'Pengeluaran/pemakaian suku cadang pada Work Order berhasil dicatat dan mengurangi stok fisik gudang.');
    }

    public function returnFromWorkOrder(Request $request, StockReservation $reservation): RedirectResponse
    {
        $this->authorize('mutateInventory', [Sparepart::class, $reservation->branch_id]);

        $validated = $request->validate([
            'qty' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->inventoryService->returnConsumedPart($reservation, (float) $validated['qty'], $validated['notes'] ?? null);

        return redirect()
            ->route('work-orders.show', [$reservation->work_order_id, 'tab' => 'sparepart'])
            ->with('status', 'Retur suku cadang dari Work Order berhasil dikembalikan ke stok fisik gudang.');
    }
}
