<?php

namespace App\Services\Integration;

use App\Contracts\VehicleIntegrationInterface;
use App\Integrations\Vehicle\HttpVehicleApiClient;
use App\Integrations\Vehicle\MockVehicleProvider;
use App\Jobs\DispatchServiceHistoryOutboxJob;
use App\Jobs\RetryVehicleIntegrationEventJob;
use App\Models\IntegrationEvent;
use App\Models\IntegrationOutbox;
use App\Models\Tenant;
use App\Models\TenantVehicleType;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class VehicleIntegrationService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function provider(): VehicleIntegrationInterface
    {
        $driver = (string) config('bms.vehicle_integration.driver', 'mock');

        return $driver === 'http'
            ? app(HttpVehicleApiClient::class)
            : app(MockVehicleProvider::class);
    }

    /**
     * @return array{results: list<array<string, mixed>>, event: IntegrationEvent}
     */
    public function searchExternalVehicles(string $keyword): array
    {
        $tenant = $this->tenantContext->tenant();
        $provider = $this->provider();

        $event = $this->createPendingEvent($provider->providerName(), 'vehicle.search', [
            'keyword' => $keyword,
        ]);

        try {
            $results = $provider->searchVehicles($tenant, $keyword);
            $this->markEventSucceeded($event, ['count' => count($results), 'items' => $results]);

            return ['results' => $results, 'event' => $event->refresh()];
        } catch (Throwable $e) {
            $this->handleEventFailure($event, $e, false);
            throw $e;
        }
    }

    /**
     * @return array{vehicle: array<string, mixed>|null, event: IntegrationEvent}
     */
    public function getExternalVehicleDetail(string $externalVehicleId): array
    {
        $tenant = $this->tenantContext->tenant();
        $provider = $this->provider();

        $event = $this->createPendingEvent($provider->providerName(), 'vehicle.detail', [
            'external_vehicle_id' => $externalVehicleId,
        ], externalId: $externalVehicleId);

        try {
            $detail = $provider->getVehicleDetail($tenant, $externalVehicleId);
            $this->markEventSucceeded($event, ['vehicle' => $detail]);

            return ['vehicle' => $detail, 'event' => $event->refresh()];
        } catch (Throwable $e) {
            $this->handleEventFailure($event, $e, false);
            throw $e;
        }
    }

    public function requestVehicleRegistration(Vehicle $vehicle, bool $simulateFailure = false): IntegrationEvent
    {
        $tenant = $this->tenantContext->tenant();
        $provider = $this->provider();

        $payload = [
            'local_vehicle_uuid' => $vehicle->uuid,
            'plate_number' => $vehicle->plate_number,
            'vin' => $vehicle->vin,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'production_year' => $vehicle->production_year,
            'current_odometer' => $vehicle->current_odometer,
            'simulate_failure' => $simulateFailure,
        ];

        $event = $this->createPendingEvent(
            $provider->providerName(),
            'vehicle.register_request',
            $payload,
            Vehicle::class,
            $vehicle->id,
            $vehicle->external_vehicle_id
        );

        $vehicle->update(['integration_status' => 'pending_sync']);

        try {
            $result = $provider->registerVehicleRequest($tenant, $payload);
            $externalId = $result['external_vehicle_id'] ?? $vehicle->external_vehicle_id;

            $vehicle->update([
                'external_vehicle_id' => $externalId,
                'integration_status' => 'synced',
                'last_synced_at' => now(),
            ]);

            $event->update(['external_id' => $externalId]);
            $this->markEventSucceeded($event, $result);

            $this->auditLogger->log(
                action: 'integration.vehicle_registered',
                module: 'integrations',
                entity: $vehicle,
                newValues: ['external_vehicle_id' => $externalId, 'status' => 'synced'],
            );
        } catch (Throwable $e) {
            $vehicle->update(['integration_status' => 'sync_failed']);
            $this->handleEventFailure($event, $e, queueRetry: false);
        }

        return $event->refresh();
    }

    public function requestOdometerUpdate(Vehicle $vehicle, int $odometer): IntegrationEvent
    {
        $tenant = $this->tenantContext->tenant();
        $provider = $this->provider();
        $externalId = $vehicle->external_vehicle_id ?: 'LOCAL-UNLINKED-'.$vehicle->uuid;

        $payload = [
            'external_vehicle_id' => $externalId,
            'odometer' => $odometer,
        ];

        $event = $this->createPendingEvent(
            $provider->providerName(),
            'vehicle.odometer_update_request',
            $payload,
            Vehicle::class,
            $vehicle->id,
            $externalId
        );

        try {
            $result = $provider->updateOdometerRequest($tenant, $externalId, $odometer);
            $vehicle->update([
                'integration_status' => 'synced',
                'last_synced_at' => now(),
            ]);
            $this->markEventSucceeded($event, $result);
        } catch (Throwable $e) {
            $vehicle->update(['integration_status' => 'sync_failed']);
            $this->handleEventFailure($event, $e, queueRetry: false);
        }

        return $event->refresh();
    }

    public function retryEvent(IntegrationEvent $event): IntegrationEvent
    {
        if ($event->status === 'succeeded') {
            return $event;
        }

        $event->increment('attempts');
        $event->refresh();

        $tenant = $this->tenantContext->tenant();
        $provider = $this->provider();
        $payload = $event->request_payload ?? [];

        try {
            $result = match ($event->event_type) {
                'vehicle.register_request' => $provider->registerVehicleRequest(
                    $tenant,
                    array_key_exists('force_fail_on_retry', $payload)
                        ? array_merge($payload, ['simulate_failure' => (bool) $payload['force_fail_on_retry']])
                        : array_merge($payload, ['simulate_failure' => false])
                ),
                'vehicle.odometer_update_request' => $provider->updateOdometerRequest(
                    $tenant,
                    (string) ($payload['external_vehicle_id'] ?? $event->external_id),
                    (int) ($payload['odometer'] ?? 0)
                ),
                default => ['retried' => true],
            };

            if ($event->entity_type === Vehicle::class && $event->entity_id) {
                $vehicle = Vehicle::query()->find($event->entity_id);
                if ($vehicle) {
                    $vehicle->update([
                        'external_vehicle_id' => $result['external_vehicle_id'] ?? $vehicle->external_vehicle_id,
                        'integration_status' => 'synced',
                        'last_synced_at' => now(),
                    ]);
                }
            }

            $this->markEventSucceeded($event, $result);
        } catch (Throwable $e) {
            $this->handleEventFailure($event, $e, queueRetry: false);
        }

        return $event->refresh();
    }

    public function dispatchAsyncRetry(IntegrationEvent $event): void
    {
        RetryVehicleIntegrationEventJob::dispatch($event->tenant_id, $event->id);
    }

    /**
     * Menulis event riwayat servis ke integration_outboxes secara idempoten saat Work Order selesai,
     * lalu mencoba mengirimkannya tanpa pernah membatalkan/menghambat penyelesaian Work Order apabila gagal.
     */
    public function enqueueAndDispatchServiceHistory(WorkOrder $workOrder): ?IntegrationOutbox
    {
        if (! Schema::hasTable('integration_outboxes')) {
            return null;
        }

        $workOrder->loadMissing(['vehicle', 'customer', 'branch', 'items']);
        $vehicle = $workOrder->vehicle;
        $odometerOut = (int) ($workOrder->odometer_out ?: $workOrder->odometer);

        $intervalKm = 10000;
        $intervalMonths = 6;
        if ($vehicle?->vehicle_type_id) {
            $tvt = TenantVehicleType::withoutGlobalScopes()
                ->where('tenant_id', $workOrder->tenant_id)
                ->where('vehicle_type_id', $vehicle->vehicle_type_id)
                ->first();
            if ($tvt) {
                $intervalKm = (int) ($tvt->service_interval_km ?: 10000);
                $intervalMonths = (int) ($tvt->service_interval_months ?: 6);
            }
        }

        $activeItems = $workOrder->items->where('work_status', '!=', 'cancelled')->where('is_approved', true);
        $servicesPayload = $activeItems->where('item_type', 'service')->map(fn ($it) => [
            'code' => $it->item_code_snapshot,
            'name' => $it->item_name,
            'qty' => (float) $it->qty,
        ])->values()->all();

        $partsPayload = $activeItems->where('item_type', 'sparepart')->map(fn ($it) => [
            'sku' => $it->item_code_snapshot,
            'name' => $it->item_name,
            'qty' => (float) $it->qty,
        ])->values()->all();

        $externalVehicleId = $vehicle?->external_vehicle_id ?: ('LOCAL-UNLINKED-'.($vehicle?->uuid ?? $workOrder->uuid));
        $idempotencyKey = 'WO-HIST-'.$workOrder->uuid;

        $payload = [
            'event_type' => 'work_order.service_history_completed',
            'external_vehicle_id' => $externalVehicleId,
            'work_order_uuid' => $workOrder->uuid,
            'wo_number' => $workOrder->wo_number,
            'plate_number' => $vehicle?->plate_number,
            'service_date' => ($workOrder->completed_at ?? now())->toDateString(),
            'completed_at' => ($workOrder->completed_at ?? now())->toIso8601String(),
            'odometer_in' => (int) $workOrder->odometer,
            'odometer_out' => $odometerOut,
            'complaint' => $workOrder->complaint,
            'advisor_notes' => $workOrder->advisor_notes,
            'services_performed' => $servicesPayload,
            'spareparts_replaced' => $partsPayload,
            'next_service_recommendation_km' => $odometerOut + $intervalKm,
            'next_service_recommendation_date' => now()->addMonths($intervalMonths)->toDateString(),
        ];

        $outbox = IntegrationOutbox::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $workOrder->tenant_id,
                'idempotency_key' => $idempotencyKey,
            ],
            [
                'branch_id' => $workOrder->branch_id,
                'work_order_id' => $workOrder->id,
                'vehicle_id' => $workOrder->vehicle_id,
                'event_type' => 'work_order.service_history_completed',
                'external_vehicle_id' => $externalVehicleId,
                'payload' => $payload,
                'status' => 'pending',
                'attempts' => 0,
                'max_attempts' => (int) config('bms.vehicle_integration.max_retry_attempts', 3),
            ]
        );

        if ($outbox->status === 'synced') {
            return $outbox;
        }

        return $this->processServiceHistoryOutbox($outbox);
    }

    public function processServiceHistoryOutbox(IntegrationOutbox $outbox): IntegrationOutbox
    {
        if ($outbox->status === 'synced') {
            return $outbox;
        }

        $tenant = $this->tenantContext->tenant()
            ?? Tenant::withoutGlobalScopes()->find($outbox->tenant_id);

        if (! $tenant) {
            return $outbox;
        }

        $nextAttempt = (int) $outbox->attempts + 1;
        $outbox->update([
            'status' => 'processing',
            'attempts' => $nextAttempt,
        ]);

        $provider = $this->provider();
        $payload = $outbox->payload ?? [];

        try {
            $result = $provider->pushServiceHistory($tenant, $payload);

            $outbox->update([
                'response_payload' => $result,
                'status' => 'synced',
                'last_error' => null,
                'next_retry_at' => null,
                'synced_at' => now(),
            ]);

            if ($outbox->vehicle_id) {
                Vehicle::withoutGlobalScopes()
                    ->whereKey($outbox->vehicle_id)
                    ->update([
                        'integration_status' => 'synced',
                        'last_synced_at' => now(),
                    ]);
            }

            if ($this->tenantContext->hasTenant()) {
                $this->auditLogger->log(
                    action: 'integration.service_history_synced',
                    module: 'integrations',
                    entity: $outbox,
                    newValues: [
                        'work_order_id' => $outbox->work_order_id,
                        'external_vehicle_id' => $outbox->external_vehicle_id,
                        'status' => 'synced',
                    ],
                    branchId: $outbox->branch_id,
                );
            }
        } catch (Throwable $e) {
            $canRetry = $nextAttempt < (int) $outbox->max_attempts;
            $outbox->update([
                'status' => $canRetry ? 'retrying' : 'failed',
                'last_error' => $e->getMessage(),
                'next_retry_at' => $canRetry ? now()->addMinutes(5 * $nextAttempt) : null,
            ]);

            if ($outbox->vehicle_id) {
                Vehicle::withoutGlobalScopes()
                    ->whereKey($outbox->vehicle_id)
                    ->update(['integration_status' => 'pending_sync']);
            }
        }

        return $outbox->fresh();
    }

    public function processDueOutboxes(int $limit = 50): int
    {
        $dueItems = IntegrationOutbox::withoutGlobalScopes()
            ->whereIn('status', ['pending', 'retrying'])
            ->where(function ($q): void {
                $q->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($dueItems as $item) {
            DispatchServiceHistoryOutboxJob::dispatch($item->tenant_id, $item->id);
        }

        return $dueItems->count();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createPendingEvent(
        string $providerName,
        string $eventType,
        array $payload,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $externalId = null,
    ): IntegrationEvent {
        return IntegrationEvent::query()->create([
            'event_uuid' => (string) Str::uuid7(),
            'user_id' => $this->tenantContext->user()?->id,
            'provider' => $providerName,
            'direction' => 'outbound',
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'external_id' => $externalId,
            'request_payload' => $payload,
            'status' => 'processing',
            'attempts' => 1,
            'max_attempts' => (int) config('bms.vehicle_integration.max_retry_attempts', 3),
        ]);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function markEventSucceeded(IntegrationEvent $event, array $response): void
    {
        $event->update([
            'response_payload' => $response,
            'status' => 'succeeded',
            'error_message' => null,
            'next_retry_at' => null,
            'processed_at' => now(),
        ]);
    }

    private function handleEventFailure(IntegrationEvent $event, Throwable $e, bool $queueRetry): void
    {
        $attempts = $event->attempts;
        $canRetry = $attempts < $event->max_attempts;

        $event->update([
            'status' => $canRetry ? 'retrying' : 'failed',
            'attempts' => $attempts + ($queueRetry ? 1 : 0),
            'error_message' => $e->getMessage(),
            'next_retry_at' => $canRetry ? now()->addMinutes(5 * $attempts) : null,
        ]);

        if ($queueRetry && $canRetry) {
            $this->dispatchAsyncRetry($event);
        }
    }
}
