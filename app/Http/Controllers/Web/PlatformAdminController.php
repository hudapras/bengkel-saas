<?php

namespace App\Http\Controllers\Web;

use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreTenantRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Observability\SystemObservabilityService;
use App\Services\SubscriptionService;
use App\Services\TenantProvisioningService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlatformAdminController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantProvisioningService $provisioningService,
        private readonly SubscriptionService $subscriptionService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function dashboard(): View
    {
        $stats = $this->tenantContext->withoutScope(fn () => [
            'total_tenants' => Tenant::query()->count(),
            'active_tenants' => Tenant::query()->where('status', TenantStatus::Active->value)->count(),
            'pending_tenants' => Tenant::query()->where('status', TenantStatus::Pending->value)->count(),
            'suspended_tenants' => Tenant::query()->where('status', TenantStatus::Suspended->value)->count(),
            'total_branches' => Branch::withoutTenantScope()->count(),
            'total_users' => User::query()->whereNotNull('tenant_id')->count(),
        ]);

        $recentTenants = Tenant::query()
            ->with('currentSubscription.plan')
            ->withCount(['branches', 'users'])
            ->latest('id')
            ->take(8)
            ->get();

        $recentLogs = AuditLog::query()
            ->with(['user', 'tenant'])
            ->latest('id')
            ->take(8)
            ->get();

        return view('platform.dashboard', compact('stats', 'recentTenants', 'recentLogs'));
    }

    public function monitoring(SystemObservabilityService $observabilityService): View
    {
        $snapshot = $observabilityService->buildOperationalSnapshot();

        return view('platform.monitoring', compact('snapshot'));
    }

    public function tenants(Request $request): View
    {
        $query = Tenant::query()
            ->with('currentSubscription.plan')
            ->withCount(['branches', 'users']);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $tenants = $query->latest('id')->paginate(12)->withQueryString();
        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('price')->get();

        return view('platform.tenants.index', compact('tenants', 'plans'));
    }

    public function storeTenant(StoreTenantRequest $request): RedirectResponse
    {
        $result = $this->provisioningService->createTenant($request->validated(), $request->user());

        return redirect()
            ->route('platform.tenants.show', $result['tenant'])
            ->with('status', "Tenant '{$result['tenant']->name}' berhasil dibuat beserta cabang utama dan akun Owner.");
    }

    public function showTenant(Request $request, Tenant $tenant): View
    {
        $purpose = (string) $request->query('purpose', 'Tinjauan administrasi langganan & profil tenant oleh Super Admin Platform');

        $this->auditLogger->log(
            action: 'platform.tenant_inspected',
            module: 'tenants',
            entity: $tenant,
            tenantId: $tenant->id,
            actor: $request->user(),
            purpose: $purpose,
        );

        $tenant->load([
            'branches',
            'subscriptions.plan',
            'subscriptions.activator',
            'currentSubscription.branchItems.branch',
        ])->loadCount(['users', 'customers', 'vehicles']);

        $plans = SubscriptionPlan::query()->orderBy('price')->get();

        return view('platform.tenants.show', compact('tenant', 'plans'));
    }

    public function activateTenant(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'max:255'],
        ]);

        $this->subscriptionService->changeTenantStatus($tenant, TenantStatus::Active->value, $request->user(), $validated['purpose']);

        return back()->with('status', "Tenant '{$tenant->name}' telah diaktifkan.");
    }

    public function suspendTenant(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'max:255'],
        ]);

        $this->subscriptionService->changeTenantStatus($tenant, TenantStatus::Suspended->value, $request->user(), $validated['purpose']);

        return back()->with('status', "Tenant '{$tenant->name}' telah ditangguhkan (suspended).");
    }

    public function updateSubscription(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'status' => ['required', Rule::in(['trial', 'active', 'past_due', 'expired', 'cancelled'])],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:36'],
            'max_branches_override' => ['nullable', 'integer', 'min:1', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
            'purpose' => ['required', 'string', 'max:255'],
        ]);

        $this->subscriptionService->activateOrUpdateSubscription($tenant, $validated, $request->user());

        return back()->with('status', 'Langganan tenant dan status cabang berhasil diperbarui secara manual.');
    }

    public function plans(): View
    {
        $plans = SubscriptionPlan::query()->withCount('subscriptions')->orderBy('price')->get();

        return view('platform.plans.index', compact('plans'));
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:subscription_plans,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
            'price' => ['required', 'numeric', 'min:0'],
            'price_per_extra_branch' => ['nullable', 'numeric', 'min:0'],
            'max_branches' => ['required', 'integer', 'min:1', 'max:500'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'features' => ['nullable', 'string'],
        ]);

        $this->subscriptionService->savePlan($validated, $request->user());

        return back()->with('status', 'Paket langganan baru berhasil disimpan.');
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('subscription_plans', 'code')->ignore($plan->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
            'price' => ['required', 'numeric', 'min:0'],
            'price_per_extra_branch' => ['nullable', 'numeric', 'min:0'],
            'max_branches' => ['required', 'integer', 'min:1', 'max:500'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'features' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');
        $this->subscriptionService->savePlan($validated, $request->user(), $plan);

        return back()->with('status', 'Paket langganan berhasil diperbarui.');
    }

    public function auditLogs(Request $request): View
    {
        $query = AuditLog::query()->with(['user', 'tenant']);

        if ($module = $request->query('module')) {
            $query->where('module', $module);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('purpose', 'like', "%{$search}%");
            });
        }

        $logs = $query->latest('id')->paginate(20)->withQueryString();

        return view('platform.audit-logs', compact('logs'));
    }
}
