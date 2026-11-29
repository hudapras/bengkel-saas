<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\StockOpname;
use App\Services\Inventory\StockOpnameService;
use App\Support\TenantContext;
use App\Support\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockOpnameApiController extends ApiController
{
    public function __construct(
        private readonly StockOpnameService $opnameService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', StockOpname::class);

        $paginator = StockOpname::query()
            ->with(['branch', 'counter', 'approver', 'items.sparepart'])
            ->latest('id')
            ->paginate((int) $request->query('per_page', 15));

        $mapped = $paginator->getCollection()->map(fn (StockOpname $op) => $this->formatOpname($op));

        return $this->paginated($mapped, $paginator, 'Daftar dokumen Stock Opname berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'opname_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sparepart_id' => ['required', 'integer', TenantRule::exists('spareparts', 'id')],
            'items.*.physical_qty' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $branchId = (int) ($validated['branch_id'] ?? $this->tenantContext->branchId());
        $this->authorize('create', [StockOpname::class, $branchId]);
        $validated['branch_id'] = $branchId;

        $opname = $this->opnameService->createOpname($validated);

        return $this->success($this->formatOpname($opname), 'Dokumen Stock Opname berhasil dibuat dan menunggu persetujuan Manager.', 201);
    }

    public function show(StockOpname $opname): JsonResponse
    {
        $this->authorize('view', $opname);

        return $this->success(
            $this->formatOpname($opname->load(['branch', 'counter', 'approver', 'items.sparepart'])),
            'Detail Stock Opname berhasil dimuat.'
        );
    }

    public function decide(Request $request, StockOpname $opname): JsonResponse
    {
        $this->authorize('approve', $opname);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->opnameService->decideOpname($opname, $validated['decision'], $validated['notes'] ?? null);

        return $this->success(
            $this->formatOpname($updated),
            $updated->status === 'approved'
                ? 'Stock Opname telah disetujui dan stok cabang telah disesuaikan.'
                : 'Stock Opname telah ditolak.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOpname(StockOpname $op): array
    {
        return [
            'id' => $op->id,
            'uuid' => $op->uuid,
            'opname_number' => $op->opname_number,
            'branch_id' => $op->branch_id,
            'branch_name' => $op->branch?->name,
            'opname_date' => $op->opname_date?->toDateString(),
            'status' => $op->status,
            'counted_by' => $op->counter?->name,
            'approved_by' => $op->approver?->name,
            'approved_at' => $op->approved_at?->toIso8601String(),
            'notes' => $op->notes,
            'rejection_reason' => $op->rejection_reason,
            'items' => $op->relationLoaded('items') ? $op->items->map(fn ($it) => [
                'sparepart_id' => $it->sparepart_id,
                'sku' => $it->sparepart?->sku,
                'name' => $it->sparepart?->name,
                'system_qty' => (float) $it->system_qty,
                'reserved_qty_snapshot' => (float) $it->reserved_qty_snapshot,
                'physical_qty' => (float) $it->physical_qty,
                'variance_qty' => (float) $it->variance_qty,
                'notes' => $it->notes,
            ])->values() : [],
        ];
    }
}
