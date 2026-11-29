<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Role\SaveRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Services\RolePermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoleWebController extends Controller
{
    public function __construct(
        private readonly RolePermissionService $roleService,
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->forCurrentTenant()
            ->with('permissions')
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $permissionsByModule = Permission::query()
            ->where('scope', 'tenant')
            ->orderBy('module')
            ->orderBy('slug')
            ->get()
            ->groupBy('module');

        return view('roles.index', compact('roles', 'permissionsByModule'));
    }

    public function store(SaveRoleRequest $request): RedirectResponse
    {
        $role = $this->roleService->createRole($request->validated());

        return back()->with('status', "Role '{$role->name}' berhasil ditambahkan.");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $role = Role::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('update', $role);

        $request->route()?->setParameter('role', $role);
        $formRequest = SaveRoleRequest::createFrom($request);
        $formRequest->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        $data = $formRequest->validated();
        if (! array_key_exists('permissions', $data)) {
            $data['permissions'] = [];
        }

        $this->roleService->updateRole($role, $data);

        return back()->with('status', "Permission untuk role '{$role->name}' berhasil disimpan.");
    }
}
