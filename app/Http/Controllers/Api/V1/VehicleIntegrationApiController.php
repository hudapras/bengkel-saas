<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\IntegrationEvent;
use App\Models\IntegrationOutbox;
use App\Models\Vehicle;
use App\Services\Integration\VehicleIntegrationService;
use App\Services\Pilot\PilotReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleIntegrationApiController extends ApiController
{
    public function __construct(
        private readonly VehicleIntegrationService $integrationService,
    ) {}

    public function search(Request $request): JsonResponse
    {
        if (! $request->user()?->hasPermissionTo('integrations.view')) {
            abort(403, 'Anda tidak memiliki izin mengakses integrasi kendaraan.');
        }

        $result = $this->integrationService->searchExternalVehicles((string) $request->query('q', ''));

        return $this->success([
            'items' => $result['results'],
            'event_uuid' => $result['event']->event_uuid,
            'status' => $result['event']->status,
        ], 'Pencarian kendaraan eksternal berhasil dijalankan.');
    }

    public function detail(Request $request, string $externalId): JsonResponse
    {
        if (! $request->user()?->hasPermissionTo('integrations.view')) {
            abort(403, 'Anda tidak memiliki izin mengakses integrasi kendaraan.');
        }

        $result = $this->integrationService->getExternalVehicleDetail($externalId);

        if ($result['vehicle'] === null) {
            return response()->json([
                'success' => false,
                'error_code' => 'EXTERNAL_VEHICLE_NOT_FOUND',
                'message' => 'Data kendaraan eksternal tidak ditemukan.',
            ], 404);
        }

        return $this->success($result['vehicle'], 'Detail kendaraan eksternal berhasil dimuat.');
    }

    public function registerRequest(Request $request, Vehicle $vehicle): JsonResponse
    {
        if (! $request->user()?->hasPermissionTo('integrations.manage')) {
            abort(403, 'Anda tidak memiliki izin mengirim sinkronisasi kendaraan.');
        }

        $event = $this->integrationService->requestVehicleRegistration(
            $vehicle,
            (bool) $request->boolean('simulate_failure')
        );

        return $this->success([
            'event_uuid' => $event->event_uuid,
            'status' => $event->status,
            'external_vehicle_id' => $vehicle->refresh()->external_vehicle_id,
            'integration_status' => $vehicle->integration_status,
        ], 'Permintaan registrasi kendaraan ke aplikasi eksternal telah diproses.');
    }

    public function odometerRequest(Request $request, Vehicle $vehicle): JsonResponse
    {
        if (! $request->user()?->hasPermissionTo('integrations.manage')) {
            abort(403, 'Anda tidak memiliki izin menyinkronkan odometer.');
        }

        $validated = $request->validate([
            'odometer' => ['required', 'integer', 'min:0', 'max:9999999'],
        ]);

        $event = $this->integrationService->requestOdometerUpdate($vehicle, (int) $validated['odometer']);

        return $this->success([
            'event_uuid' => $event->event_uuid,
            'status' => $event->status,
            'integration_status' => $vehicle->refresh()->integration_status,
        ], 'Permintaan pembaruan odometer telah diproses.');
    }

    public function outboxIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->hasPermissionTo('integrations.view'), 403);

        $allowedBranches = $user->isOwner() ? null : $user->branches()->pluck('branches.id')->all();

        $query = IntegrationOutbox::query()
            ->with(['workOrder', 'vehicle', 'branch'])
            ->when($allowedBranches !== null, fn ($q) => $q->whereIn('branch_id', $allowedBranches));
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $items = $query->latest('id')->paginate((int) $request->query('per_page', 20));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar outbox riwayat servis berhasil dimuat.');
    }

    public function retryOutbox(Request $request, IntegrationOutbox $outbox): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $user?->hasPermissionTo('integrations.manage')
            && ($user->isOwner() || $outbox->branch_id === null || $user->canAccessBranch((int) $outbox->branch_id)),
            403
        );

        $updated = $this->integrationService->processServiceHistoryOutbox($outbox);

        return $this->success($updated, 'Pengiriman ulang outbox riwayat servis telah diproses.');
    }

    public function retryEvent(Request $request, IntegrationEvent $event): JsonResponse
    {
        abort_unless($request->user()?->hasPermissionTo('integrations.manage'), 403);

        $updated = $this->integrationService->retryEvent($event);

        return $this->success($updated, 'Event integrasi kendaraan telah dicoba ulang.');
    }

    public function pilotMonitoring(Request $request, PilotReconciliationService $reconciliationService): JsonResponse
    {
        abort_unless($request->user()?->hasPermissionTo('integrations.view') || $request->user()?->hasPermissionTo('audit_logs.view'), 403);

        $data = $reconciliationService->buildPilotMonitoringDashboard((int) $request->user()->tenant_id);

        return $this->success($data, 'Ringkasan 11 indikator monitoring operasional pilot berhasil dimuat.');
    }
}
