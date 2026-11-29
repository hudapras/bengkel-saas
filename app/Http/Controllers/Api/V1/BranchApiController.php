<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Branch\SaveBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Services\BranchService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BranchApiController extends ApiController
{
    public function __construct(
        private readonly BranchService $branchService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Branch::class);

        $query = Branch::query();
        $user = $this->tenantContext->user();

        if ($user && ! $user->isOwner()) {
            $query->whereIn('id', $this->tenantContext->allowedBranchIds());
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('branch_code', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $paginator = $query->orderByDesc('is_default')->orderBy('name')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(BranchResource::collection($paginator), $paginator, 'Daftar cabang berhasil dimuat.');
    }

    public function store(SaveBranchRequest $request): JsonResponse
    {
        $branch = $this->branchService->createBranch($request->validated());

        return $this->success(new BranchResource($branch), 'Cabang berhasil ditambahkan.', 201);
    }

    public function show(Branch $branch): JsonResponse
    {
        $this->authorize('view', $branch);

        return $this->success(new BranchResource($branch), 'Detail cabang berhasil dimuat.');
    }

    public function update(SaveBranchRequest $request, Branch $branch): JsonResponse
    {
        $updated = $this->branchService->updateBranch($branch, $request->validated());

        return $this->success(new BranchResource($updated), 'Data cabang berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize('update', $branch);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $updated = $this->branchService->updateStatus($branch, $validated['status']);

        return $this->success(new BranchResource($updated), 'Status cabang berhasil diperbarui.');
    }
}
