<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogApiController extends ApiController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            if (! $user->hasPermissionTo('platform.audit_logs.view')) {
                abort(403, 'Akses audit log platform ditolak.');
            }

            $query = AuditLog::query()->with(['user', 'branch']);
        } else {
            if (! $user->hasPermissionTo('audit_logs.view')) {
                abort(403, 'Anda tidak memiliki izin melihat audit log.');
            }

            $query = AuditLog::query()
                ->with(['user', 'branch'])
                ->where('tenant_id', $this->tenantContext->tenantId());

            if (! $user->isOwner()) {
                $query->whereIn('branch_id', $this->tenantContext->allowedBranchIds());
            }
        }

        if ($module = $request->query('module')) {
            $query->where('module', $module);
        }

        if ($action = $request->query('action')) {
            $query->where('action', 'like', "%{$action}%");
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 20));

        return $this->paginated(AuditLogResource::collection($paginator), $paginator, 'Audit log berhasil dimuat.');
    }
}
