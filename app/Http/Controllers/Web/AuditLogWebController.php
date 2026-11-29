<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogWebController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user?->hasPermissionTo('audit_logs.view')) {
            abort(403);
        }

        $query = AuditLog::query()
            ->with(['user', 'branch'])
            ->where('tenant_id', $this->tenantContext->tenantId());

        if (! $user->isOwner() && ! $user->isSuperAdmin()) {
            $query->whereIn('branch_id', $this->tenantContext->allowedBranchIds());
        }

        if ($module = $request->query('module')) {
            $query->where('module', $module);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($q) => $q->where('action', 'like', "%{$search}%")
                ->orWhere('entity_id', 'like', "%{$search}%"));
        }

        $logs = $query->latest('id')->paginate(20)->withQueryString();

        return view('audit-logs.index', compact('logs'));
    }
}
