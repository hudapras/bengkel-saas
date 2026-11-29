<?php

namespace App\Jobs;

use App\Models\IntegrationOutbox;
use App\Models\Tenant;
use App\Services\Integration\VehicleIntegrationService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchServiceHistoryOutboxJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $outboxId,
    ) {}

    public function handle(TenantContext $tenantContext, VehicleIntegrationService $integrationService): void
    {
        $tenant = $tenantContext->withoutScope(fn () => Tenant::find($this->tenantId));
        if (! $tenant) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($integrationService): void {
            $outbox = IntegrationOutbox::withoutGlobalScopes()
                ->where('tenant_id', $this->tenantId)
                ->find($this->outboxId);

            if ($outbox && $outbox->status !== 'synced') {
                $integrationService->processServiceHistoryOutbox($outbox);
            }
        });
    }
}
