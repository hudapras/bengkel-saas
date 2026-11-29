<?php

namespace App\Jobs;

use App\Models\IntegrationEvent;
use App\Models\Tenant;
use App\Services\Integration\VehicleIntegrationService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RetryVehicleIntegrationEventJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $integrationEventId,
    ) {}

    public function handle(TenantContext $tenantContext, VehicleIntegrationService $integrationService): void
    {
        $tenant = $tenantContext->withoutScope(fn () => Tenant::find($this->tenantId));
        if (! $tenant) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($integrationService): void {
            $event = IntegrationEvent::query()->find($this->integrationEventId);
            if ($event) {
                $integrationService->retryEvent($event);
            }
        });
    }
}
