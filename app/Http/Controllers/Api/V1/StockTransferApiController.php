<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\StockTransfer;
use App\Services\Inventory\StockTransferService;
use App\Support\TenantContext;
use App\Support\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockTransferApiController extends ApiController
{
    public function __construct(
        private readonly StockTransferService $transferService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', StockTransfer::class);
        $user = $request->user();

        $query = StockTransfer::query()->with(['fromBranch', 'toBranch', 'dispatcher', 'receiver', 'items.sparepart']);

        if (! $user->isOwner()) {
            $allowed = $this->tenantContext->allowedBranchIds();
            $query->where(function ($q) use ($allowed): void {
                $q->whereIn('from_branch_id', $allowed)
                    ->orWhereIn('to_branch_id', $allowed);
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));
        $mapped = $paginator->getCollection()->map(fn (StockTransfer $trf) => $this->formatTransfer($trf));

        return $this->paginated($mapped, $paginator, 'Daftar transfer stok antar cabang berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'to_branch_id' => ['required', 'integer', TenantRule::exists('branches', 'id')],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $fromBranchId = (int) ($validated['from_branch_id'] ?? $this->tenantContext->branchId());
        $this->authorize('dispatchFrom', [StockTransfer::class, $fromBranchId]);
        $validated['from_branch_id'] = $fromBranchId;

        $transfer = $this->transferService->createAndDispatch($validated);

        return $this->success($this->formatTransfer($transfer), 'Transfer stok berhasil dikirim dan berstatus Dalam Perjalanan (in_transit).', 201);
    }

    public function show(StockTransfer $transfer): JsonResponse
    {
        $this->authorize('view', $transfer);

        return $this->success(
            $this->formatTransfer($transfer->load(['fromBranch', 'toBranch', 'dispatcher', 'receiver', 'items.sparepart'])),
            'Detail transfer stok berhasil dimuat.'
        );
    }

    public function receive(Request $request, StockTransfer $transfer): JsonResponse
    {
        $this->authorize('receiveInto', $transfer);

        $validated = $request->validate([
            'receive_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $received = $this->transferService->confirmReceipt($transfer, $validated['receive_notes'] ?? null);

        return $this->success($this->formatTransfer($received), 'Penerimaan transfer stok oleh cabang tujuan berhasil dikonfirmasi.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTransfer(StockTransfer $trf): array
    {
        return [
            'id' => $trf->id,
            'uuid' => $trf->uuid,
            'transfer_number' => $trf->transfer_number,
            'from_branch_id' => $trf->from_branch_id,
            'from_branch_name' => $trf->fromBranch?->name,
            'to_branch_id' => $trf->to_branch_id,
            'to_branch_name' => $trf->toBranch?->name,
            'status' => $trf->status,
            'dispatched_by' => $trf->dispatcher?->name,
            'dispatched_at' => $trf->dispatched_at?->toIso8601String(),
            'received_by' => $trf->receiver?->name,
            'received_at' => $trf->received_at?->toIso8601String(),
            'notes' => $trf->notes,
            'receive_notes' => $trf->receive_notes,
            'items' => $trf->relationLoaded('items') ? $trf->items->map(fn ($it) => [
                'sparepart_id' => $it->sparepart_id,
                'sku' => $it->sparepart?->sku,
                'name' => $it->sparepart?->name,
                'qty_requested' => (float) $it->qty_requested,
                'qty_dispatched' => (float) $it->qty_dispatched,
                'qty_received' => (float) $it->qty_received,
            ])->values() : [],
        ];
    }
}
