<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateTenantProfileRequest;
use App\Services\TenantProfileService;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantManagementWebController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantProfileService $profileService,
        private readonly TenantStorageService $storageService,
    ) {}

    public function editProfile(): View
    {
        if (! request()->user()?->hasPermissionTo('tenant_profile.view')) {
            abort(403);
        }

        return view('tenant.profile', [
            'tenant' => $this->tenantContext->tenant(),
        ]);
    }

    public function updateProfile(UpdateTenantProfileRequest $request): RedirectResponse
    {
        $this->profileService->updateProfile(
            $this->tenantContext->tenant(),
            $request->validated(),
            $request->file('logo')
        );

        return back()->with('status', 'Profil dan pengaturan bengkel berhasil disimpan.');
    }

    public function subscription(): View
    {
        if (! request()->user()?->hasPermissionTo('subscriptions.view')) {
            abort(403);
        }

        $tenant = $this->tenantContext->tenant()->load([
            'currentSubscription.plan',
            'currentSubscription.branchItems.branch',
            'subscriptions.plan',
        ]);

        return view('tenant.subscription', compact('tenant'));
    }

    public function streamFile(string $uuid): StreamedResponse
    {
        return $this->storageService->streamTenantFile($uuid);
    }
}
