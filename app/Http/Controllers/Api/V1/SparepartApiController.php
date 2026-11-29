<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Sparepart;
use App\Models\SparepartCategory;
use App\Services\Inventory\InventoryService;
use App\Support\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SparepartApiController extends ApiController
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    public function categories(): JsonResponse
    {
        $this->authorize('viewAny', Sparepart::class);

        $categories = SparepartCategory::query()->orderBy('name')->get()->map(fn (SparepartCategory $c) => [
            'id' => $c->id,
            'uuid' => $c->uuid,
            'code' => $c->code,
            'name' => $c->name,
            'parent_id' => $c->parent_id,
            'is_active' => (bool) $c->is_active,
        ]);

        return $this->success($categories, 'Kategori suku cadang berhasil dimuat.');
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $this->authorize('manage', Sparepart::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', TenantRule::unique('sparepart_categories', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', TenantRule::exists('sparepart_categories', 'id')],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $category = $this->inventoryService->createCategory($validated);

        return $this->success([
            'id' => $category->id,
            'uuid' => $category->uuid,
            'code' => $category->code,
            'name' => $category->name,
        ], 'Kategori suku cadang berhasil dibuat.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Sparepart::class);
        $user = $request->user();
        $canSeeCost = $user->hasPermissionTo('spareparts.manage') || $user->isOwner() || $user->hasRole('manager');

        $query = Sparepart::query()->with(['category', 'branchInventories' => function ($q) use ($user): void {
            $q->where('tenant_id', $user->tenant_id);
            if (! $user->isOwner()) {
                $q->whereIn('branch_id', $user->branches()->pluck('branches.id')->all());
            }
        }]);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%");
            });
        }

        if ($catId = $request->query('category_id')) {
            $query->where('category_id', (int) $catId);
        }

        $paginator = $query->orderBy('name')->paginate((int) $request->query('per_page', 20));

        $mapped = $paginator->getCollection()->map(fn (Sparepart $p) => [
            'id' => $p->id,
            'uuid' => $p->uuid,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'name' => $p->name,
            'brand' => $p->brand,
            'unit' => $p->unit,
            'category' => $p->category ? ['id' => $p->category->id, 'name' => $p->category->name] : null,
            'cost_price' => $canSeeCost ? (float) $p->cost_price : null,
            'selling_price' => (float) $p->selling_price,
            'default_min_stock' => (float) $p->default_min_stock,
            'is_active' => (bool) $p->is_active,
            'branch_stocks' => $p->branchInventories->map(fn ($inv) => [
                'branch_id' => $inv->branch_id,
                'qty_on_hand' => (float) $inv->qty_on_hand,
                'qty_reserved' => (float) $inv->qty_reserved,
                'qty_available' => $inv->availableQty(),
                'min_stock' => (float) $inv->min_stock,
                'is_low_stock' => $inv->isLowStock(),
            ])->values(),
        ]);

        return $this->paginated($mapped, $paginator, 'Daftar suku cadang berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', Sparepart::class);

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', TenantRule::exists('sparepart_categories', 'id')],
            'sku' => ['required', 'string', 'max:60', TenantRule::unique('spareparts', 'sku')],
            'barcode' => ['nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:80'],
            'unit' => ['nullable', 'string', 'max:30'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'default_min_stock' => ['nullable', 'numeric', 'min:0'],
            'initial_qty' => ['nullable', 'numeric', 'min:0'],
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($validated['branch_id']) && ! $request->user()->canAccessBranch((int) $validated['branch_id'])) {
            abort(403, 'Anda tidak memiliki akses ke cabang untuk pengisian stok awal tersebut.');
        }

        $sparepart = $this->inventoryService->createSparepart($validated);

        return $this->success([
            'id' => $sparepart->id,
            'uuid' => $sparepart->uuid,
            'sku' => $sparepart->sku,
            'name' => $sparepart->name,
            'selling_price' => (float) $sparepart->selling_price,
        ], 'Master suku cadang berhasil ditambahkan.', 201);
    }

    public function show(Request $request, Sparepart $sparepart): JsonResponse
    {
        $this->authorize('view', $sparepart);
        $user = $request->user();
        $canSeeCost = $user->hasPermissionTo('spareparts.manage') || $user->isOwner() || $user->hasRole('manager');

        $sparepart->load(['category', 'branchInventories.branch']);
        $inventories = $user->isOwner()
            ? $sparepart->branchInventories
            : $sparepart->branchInventories->filter(fn ($inv) => $user->canAccessBranch($inv->branch_id));

        return $this->success([
            'id' => $sparepart->id,
            'uuid' => $sparepart->uuid,
            'sku' => $sparepart->sku,
            'barcode' => $sparepart->barcode,
            'name' => $sparepart->name,
            'brand' => $sparepart->brand,
            'unit' => $sparepart->unit,
            'cost_price' => $canSeeCost ? (float) $sparepart->cost_price : null,
            'selling_price' => (float) $sparepart->selling_price,
            'default_min_stock' => (float) $sparepart->default_min_stock,
            'is_active' => (bool) $sparepart->is_active,
            'inventories' => $inventories->map(fn ($inv) => [
                'branch_id' => $inv->branch_id,
                'branch_name' => $inv->branch?->name,
                'qty_on_hand' => (float) $inv->qty_on_hand,
                'qty_reserved' => (float) $inv->qty_reserved,
                'qty_available' => $inv->availableQty(),
                'min_stock' => (float) $inv->min_stock,
                'average_cost' => $canSeeCost ? (float) $inv->average_cost : null,
                'rack_location' => $inv->rack_location,
            ])->values(),
        ], 'Detail suku cadang berhasil dimuat.');
    }

    public function update(Request $request, Sparepart $sparepart): JsonResponse
    {
        $this->authorize('manage', Sparepart::class);

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', TenantRule::exists('sparepart_categories', 'id')],
            'sku' => ['sometimes', 'string', 'max:60', TenantRule::unique('spareparts', 'sku', $sparepart->id)],
            'barcode' => ['nullable', 'string', 'max:80'],
            'name' => ['sometimes', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:80'],
            'unit' => ['sometimes', 'string', 'max:30'],
            'cost_price' => ['sometimes', 'numeric', 'min:0'],
            'selling_price' => ['sometimes', 'numeric', 'min:0'],
            'default_min_stock' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->inventoryService->updateSparepart($sparepart, $validated);

        return $this->success([
            'id' => $updated->id,
            'sku' => $updated->sku,
            'name' => $updated->name,
            'selling_price' => (float) $updated->selling_price,
            'is_active' => (bool) $updated->is_active,
        ], 'Data suku cadang berhasil diperbarui.');
    }
}
