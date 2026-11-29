<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\InviteUserRequest;
use App\Http\Requests\User\SaveUserRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class UserWebController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()->forCurrentTenant()->with(['roles', 'branches']);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }

        if ($roleSlug = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('slug', $roleSlug));
        }

        if ($branchId = $request->query('branch_id')) {
            $query->whereHas('branches', fn ($q) => $q->where('branches.id', (int) $branchId));
        }

        $users = $query->orderBy('name')->paginate(15)->withQueryString();
        $roles = Role::query()->forCurrentTenant()->orderBy('name')->get();
        $branches = Branch::query()->orderBy('name')->get();
        $pendingInvitations = UserInvitation::query()
            ->with(['role', 'inviter'])
            ->whereNull('accepted_at')
            ->latest('id')
            ->take(10)
            ->get();

        return view('users.index', compact('users', 'roles', 'branches', 'pendingInvitations'));
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $user = $this->userService->createUser($request->validated());

        return redirect()->route('users.show', $user->id)->with('status', "Pengguna '{$user->name}' berhasil ditambahkan.");
    }

    public function invite(InviteUserRequest $request): RedirectResponse
    {
        $result = $this->userService->inviteUser($request->validated());

        return back()
            ->with('status', "Undangan berhasil dikirim ke {$result['invitation']->email}.")
            ->with('invitation_link', $result['accept_url']);
    }

    public function show(int $id): View
    {
        $targetUser = User::query()->forCurrentTenant()->with(['roles', 'branches'])->findOrFail($id);
        $this->authorize('view', $targetUser);

        $roles = Role::query()->forCurrentTenant()->orderBy('name')->get();
        $branches = Branch::query()->orderBy('name')->get();

        return view('users.show', compact('targetUser', 'roles', 'branches'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('update', $targetUser);

        $request->route()?->setParameter('user', $targetUser);
        $formRequest = SaveUserRequest::createFrom($request);
        $formRequest->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        $this->userService->updateUser($targetUser, $formRequest->validated());

        return back()->with('status', 'Data pengguna, role, dan cabang berhasil diperbarui.');
    }

    public function deactivate(int $id): RedirectResponse
    {
        $targetUser = User::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('delete', $targetUser);

        $this->userService->deactivateUser($targetUser);

        return back()->with('status', 'Pengguna berhasil dinonaktifkan.');
    }

    public function resetPassword(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::query()->forCurrentTenant()->findOrFail($id);
        $this->authorize('update', $targetUser);

        $validated = $request->validate([
            'new_password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $this->userService->resetPassword($targetUser, $validated['new_password']);

        return back()->with('status', "Kata sandi untuk {$targetUser->name} berhasil diatur ulang.");
    }
}
