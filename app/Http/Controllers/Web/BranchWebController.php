<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Branch\SaveBranchRequest;
use App\Models\Branch;
use App\Services\BranchService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BranchWebController extends Controller
{
    public function __construct(
        private readonly BranchService $branchService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Branch::class);

        $query = Branch::query()->withCount('users');
        if (! $request->user()->isOwner()) {
            $query->whereIn('id', $this->tenantContext->allowedBranchIds());
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('branch_code', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%"));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $branches = $query->orderByDesc('is_default')->orderBy('name')->paginate(12)->withQueryString();

        return view('branches.index', compact('branches'));
    }

    public function store(SaveBranchRequest $request): RedirectResponse
    {
        $branch = $this->branchService->createBranch($request->validated());

        return redirect()->route('branches.show', $branch)->with('status', "Cabang '{$branch->name}' berhasil ditambahkan.");
    }

    public function show(Branch $branch): View
    {
        $this->authorize('view', $branch);
        $branch->load('users.roles');

        return view('branches.show', compact('branch'));
    }

    public function update(SaveBranchRequest $request, Branch $branch): RedirectResponse
    {
        $this->branchService->updateBranch($branch, $request->validated());

        return back()->with('status', 'Informasi cabang berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorize('update', $branch);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $this->branchService->updateStatus($branch, $validated['status']);

        return back()->with('status', 'Status cabang berhasil diperbarui.');
    }
}
