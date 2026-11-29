<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthApiController extends ApiController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authService->verifyCredentials(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        $deviceName = $request->input('device_name', 'bms-api-client');
        $token = $user->createToken($deviceName)->plainTextToken;

        $user->load(['roles.permissions', 'branches', 'tenant.currentSubscription.plan']);

        return $this->success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
            'tenant' => $user->tenant ? new TenantResource($user->tenant) : null,
        ], 'Login berhasil.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $user->currentAccessToken()?->delete();
            $this->authService->logLogout($user);
        }

        return $this->success(null, 'Logout berhasil.');
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $revokedCount = $user->tokens()->delete();
            $this->authService->logLogout($user);

            return $this->success([
                'revoked_tokens_count' => $revokedCount,
            ], 'Seluruh sesi perangkat berhasil dicabut.');
        }

        return $this->success(['revoked_tokens_count' => 0], 'Logout berhasil.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles.permissions', 'branches', 'tenant.currentSubscription.plan']);

        return $this->success([
            'user' => new UserResource($user),
            'tenant' => $user->tenant ? new TenantResource($user->tenant) : null,
            'active_branch_id' => $this->tenantContext->branchId(),
        ], 'Profil pengguna berhasil dimuat.');
    }
}
