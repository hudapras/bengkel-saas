<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\User\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserApiController extends ApiController
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()
            ->forCurrentTenant()
            ->with(['roles.permissions', 'branches']);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($roleSlug = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('slug', $roleSlug));
        }

        if ($branchId = $request->query('branch_id')) {
            $query->whereHas('branches', fn ($q) => $q->where('branches.id', (int) $branchId));
        }

        $paginator = $query->orderBy('name')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(UserResource::collection($paginator), $paginator, 'Daftar pengguna berhasil dimuat.');
    }

    public function store(SaveUserRequest $request): JsonResponse
    {
        $user = $this->userService->createUser($request->validated());

        return $this->success(new UserResource($user), 'Pengguna berhasil ditambahkan.', 201);
    }

    public function show(int $id): JsonResponse
    {
        $user = User::query()->forCurrentTenant()->with(['roles.permissions', 'branches'])->findOrFail($id);
        $this->authorize('view', $user);

        return $this->success(new UserResource($user), 'Detail pengguna berhasil dimuat.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('update', $user);

        $request->route()?->setParameter('user', $user);
        $formRequest = SaveUserRequest::createFrom($request);
        $formRequest->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        $updated = $this->userService->updateUser($user, $formRequest->validated());

        return $this->success(new UserResource($updated), 'Data pengguna berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $user = User::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('delete', $user);

        $deactivated = $this->userService->deactivateUser($user);

        return $this->success(new UserResource($deactivated->load(['roles', 'branches'])), 'Pengguna berhasil dinonaktifkan.');
    }
}
