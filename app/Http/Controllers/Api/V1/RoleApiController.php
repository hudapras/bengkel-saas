<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Role\SaveRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Services\RolePermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleApiController extends ApiController
{
    public function __construct(
        private readonly RolePermissionService $roleService,
    ) {}

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->forCurrentTenant()
            ->with('permissions')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        return $this->success(RoleResource::collection($roles), 'Daftar role & permission berhasil dimuat.');
    }

    public function store(SaveRoleRequest $request): JsonResponse
    {
        $role = $this->roleService->createRole($request->validated());

        return $this->success(new RoleResource($role), 'Role baru berhasil dibuat.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $role = Role::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('update', $role);

        $request->route()?->setParameter('role', $role);
        $formRequest = SaveRoleRequest::createFrom($request);
        $formRequest->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        $updated = $this->roleService->updateRole($role, $formRequest->validated());

        return $this->success(new RoleResource($updated), 'Konfigurasi role & permission berhasil diperbarui.');
    }
}
