<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IntegrationEvent;
use App\Models\IntegrationOutbox;
use App\Models\PaymentWebhookLog;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\Pilot\PilotReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationMonitoringWebController extends Controller
{
    public function __construct(
        private readonly VehicleIntegrationService $integrationService,
        private readonly PilotReconciliationService $reconciliationService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('integrations.view'), 403);

        $allowedBranches = $user->isOwner() ? null : $user->branches()->pluck('branches.id')->all();

        $outboxes = IntegrationOutbox::query()
            ->with(['workOrder', 'vehicle', 'branch'])
            ->when($allowedBranches !== null, fn ($q) => $q->whereIn('branch_id', $allowedBranches))
            ->latest('id')
            ->paginate(15);

        $events = IntegrationEvent::query()
            ->latest('id')
            ->limit(15)
            ->get();

        $webhookLogs = PaymentWebhookLog::query()
            ->where('tenant_id', $user->tenant_id)
            ->latest('id')
            ->limit(15)
            ->get();

        $monitoring = $this->reconciliationService->buildPilotMonitoringDashboard((int) $user->tenant_id);
        $failedJobsCount = $monitoring['indicators']['failed_queue_jobs_count'];

        return view('integrations.index', compact('outboxes', 'events', 'webhookLogs', 'failedJobsCount', 'monitoring'));
    }

    public function retryOutbox(Request $request, IntegrationOutbox $outbox): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo('integrations.manage')
            && ($user->isOwner() || $outbox->branch_id === null || $user->canAccessBranch((int) $outbox->branch_id)),
            403
        );

        $updated = $this->integrationService->processServiceHistoryOutbox($outbox);

        return back()->with('status', "Outbox {$updated->idempotency_key} telah diproses ulang (status: {$updated->status}).");
    }

    public function retryEvent(Request $request, IntegrationEvent $event): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo('integrations.manage'), 403);

        $updated = $this->integrationService->retryEvent($event);

        return back()->with('status', "Event integrasi {$updated->event_uuid} telah dicoba ulang (status: {$updated->status}).");
    }
}
