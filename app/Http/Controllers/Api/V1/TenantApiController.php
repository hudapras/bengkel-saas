<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Platform\StoreTenantRequest;
use App\Http\Requests\Tenant\UpdateTenantProfileRequest;
use App\Http\Resources\TenantResource;
use App\Models\Tenant;
use App\Services\TenantProfileService;
use App\Services\TenantProvisioningService;
use App\Services\TenantStorageService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantApiController extends ApiController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantProfileService $profileService,
        private readonly TenantProvisioningService $provisioningService,
        private readonly TenantStorageService $storageService,
    ) {}

    public function showOwn(): JsonResponse
    {
        $user = $this->tenantContext->user();
        if (! $user?->hasPermissionTo('tenant_profile.view') && ! $user?->isOwner()) {
            abort(403, 'Anda tidak memiliki izin melihat profil bengkel.');
        }

        $tenant = $this->tenantContext->tenant()->load('currentSubscription.plan');

        return $this->success(new TenantResource($tenant), 'Profil bengkel berhasil dimuat.');
    }

    public function updateOwn(UpdateTenantProfileRequest $request): JsonResponse
    {
        $tenant = $this->tenantContext->tenant();
        $updated = $this->profileService->updateProfile(
            $tenant,
            $request->validated(),
            $request->file('logo')
        );

        return $this->success(new TenantResource($updated->load('currentSubscription.plan')), 'Profil bengkel berhasil diperbarui.');
    }

    public function streamFile(string $uuid): StreamedResponse
    {
        return $this->storageService->streamTenantFile($uuid);
    }

    public function indexPlatform(Request $request): JsonResponse
    {
        $query = Tenant::query()->with('currentSubscription.plan');

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(TenantResource::collection($paginator), $paginator, 'Daftar tenant berhasil dimuat.');
    }

    public function storePlatform(StoreTenantRequest $request): JsonResponse
    {
        $result = $this->provisioningService->createTenant($request->validated(), $request->user());

        return $this->success(
            new TenantResource($result['tenant']->load('currentSubscription.plan')),
            'Tenant bengkel baru berhasil dibuat.',
            201
        );
    }
}
