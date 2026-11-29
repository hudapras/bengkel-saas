<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\MechanicAssignment;
use App\Models\WorkOrder;
use App\Services\Mechanic\MechanicService;
use App\Support\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class MechanicTaskApiController extends ApiController
{
    public function __construct(
        private readonly MechanicService $mechanicService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MechanicAssignment::class);
        $user = $request->user();

        $query = MechanicAssignment::query()->with(['workOrder.vehicle', 'workOrder.customer', 'mechanic', 'workOrderItem']);

        if ($user->isPureMechanic()) {
            $query->where('mechanic_id', $user->id);
        } elseif ($mechanicId = $request->query('mechanic_id')) {
            $query->where('mechanic_id', (int) $mechanicId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        $mapped = $paginator->getCollection()->map(fn (MechanicAssignment $asg) => [
            'id' => $asg->id,
            'uuid' => $asg->uuid,
            'work_order_id' => $asg->work_order_id,
            'wo_number' => $asg->workOrder?->wo_number,
            'wo_status' => $asg->workOrder?->status,
            'has_approved_estimate' => (bool) $asg->workOrder?->has_approved_estimate,
            'plate_number' => $asg->workOrder?->vehicle?->plate_number,
            'vehicle_label' => trim(($asg->workOrder?->vehicle?->brand ?? '').' '.($asg->workOrder?->vehicle?->model ?? '')),
            'work_order_item_id' => $asg->work_order_item_id,
            'item_name' => $asg->workOrderItem?->item_name,
            'mechanic_id' => $asg->mechanic_id,
            'mechanic_name' => $asg->mechanic?->name,
            'assignment_role' => $asg->assignment_role,
            'status' => $asg->status,
            'estimated_minutes' => $asg->estimated_minutes,
            'actual_minutes' => $asg->actual_minutes,
            'rework_count' => (int) ($asg->rework_count ?? 0),
            'rework_notes' => $asg->rework_notes,
            'started_at' => $asg->started_at?->toIso8601String(),
            'completed_at' => $asg->completed_at?->toIso8601String(),
            'notes' => $asg->notes,
        ]);

        return $this->paginated(JsonResource::collection($mapped), $paginator, 'Daftar tugas mekanik berhasil dimuat.');
    }

    public function assign(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('assign', [MechanicAssignment::class, $workOrder]);

        $validated = $request->validate([
            'mechanic_id' => ['required', 'integer', TenantRule::exists('users', 'id')],
            'work_order_item_id' => ['nullable', 'integer'],
            'assignment_role' => ['nullable', Rule::in(['lead', 'assistant', 'specialist'])],
            'estimated_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $assignment = $this->mechanicService->assignMechanic($workOrder, $validated);

        return $this->success([
            'id' => $assignment->id,
            'uuid' => $assignment->uuid,
            'work_order_id' => $assignment->work_order_id,
            'mechanic_id' => $assignment->mechanic_id,
            'mechanic_name' => $assignment->mechanic?->name,
            'assignment_role' => $assignment->assignment_role,
            'status' => $assignment->status,
        ], 'Mekanik berhasil ditugaskan pada Work Order.', 201);
    }

    public function logsByWorkOrder(WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        $logs = $workOrder->mechanicWorkLogs()->with(['mechanic', 'workOrderItem'])->get()->map(fn ($log) => [
            'id' => $log->id,
            'uuid' => $log->uuid,
            'mechanic_id' => $log->mechanic_id,
            'mechanic_name' => $log->mechanic?->name,
            'work_order_item_id' => $log->work_order_item_id,
            'item_name' => $log->workOrderItem?->item_name,
            'client_draft_uuid' => $log->client_draft_uuid,
            'log_type' => $log->log_type,
            'logged_at' => $log->logged_at?->toIso8601String(),
            'duration_minutes' => $log->duration_minutes,
            'notes' => $log->notes,
            'checklist_payload' => $log->checklist_payload,
            'requested_items_payload' => $log->requested_items_payload,
            'followup_status' => $log->followup_status,
            'has_photo' => $log->photo_tenant_file_id !== null,
        ]);

        return $this->success($logs, 'Riwayat aktivitas mekanik berhasil dimuat.');
    }

    public function storeLog(Request $request, WorkOrder $workOrder): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('mechanic_tasks.execute')) {
            abort(403, 'Anda tidak memiliki hak eksekusi tugas mekanik.');
        }

        $validated = $request->validate([
            'mechanic_assignment_id' => ['nullable', 'integer'],
            'work_order_item_id' => ['nullable', 'integer'],
            'client_draft_uuid' => ['nullable', 'string', 'max:64'],
            'log_type' => ['required', Rule::in(['start', 'pause', 'resume', 'complete', 'progress_note', 'additional_finding', 'part_request', 'checklist'])],
            'logged_at' => ['nullable', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'checklist_payload' => ['nullable', 'array'],
            'requested_items_payload' => ['nullable', 'array'],
            'requested_items_payload.*.item_type' => ['required_with:requested_items_payload', Rule::in(['service', 'sparepart', 'additional_fee'])],
            'requested_items_payload.*.item_name' => ['required_with:requested_items_payload', 'string', 'max:180'],
            'requested_items_payload.*.qty' => ['nullable', 'numeric', 'min:0.01'],
            'requested_items_payload.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $log = $this->mechanicService->recordWorkLog(
            workOrder: $workOrder,
            actor: $request->user(),
            data: $validated,
            photo: $request->file('photo'),
        );

        return $this->success([
            'id' => $log->id,
            'uuid' => $log->uuid,
            'log_type' => $log->log_type,
            'followup_status' => $log->followup_status,
            'client_draft_uuid' => $log->client_draft_uuid,
            'assignment_status' => $log->assignment?->status,
            'duration_minutes' => $log->duration_minutes,
        ], 'Aktivitas kerja mekanik berhasil dicatat.', 201);
    }

    /**
     * Sinkronisasi kumpulan draft offline mekanik secara idempoten (client_draft_uuid).
     */
    public function syncBatch(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('mechanic_tasks.execute')) {
            abort(403, 'Anda tidak memiliki hak sinkronisasi draft mekanik.');
        }

        $validated = $request->validate([
            'drafts' => ['required', 'array', 'min:1', 'max:50'],
            'drafts.*.work_order_id' => ['required', 'integer', TenantRule::exists('work_orders', 'id')],
            'drafts.*.client_draft_uuid' => ['required', 'string', 'max:64'],
            'drafts.*.mechanic_assignment_id' => ['nullable', 'integer'],
            'drafts.*.work_order_item_id' => ['nullable', 'integer'],
            'drafts.*.log_type' => ['required', Rule::in(['start', 'pause', 'resume', 'complete', 'progress_note', 'additional_finding', 'part_request', 'checklist'])],
            'drafts.*.logged_at' => ['nullable', 'date'],
            'drafts.*.duration_minutes' => ['nullable', 'integer', 'min:0'],
            'drafts.*.notes' => ['nullable', 'string', 'max:2000'],
            'drafts.*.checklist_payload' => ['nullable', 'array'],
            'drafts.*.requested_items_payload' => ['nullable', 'array'],
        ]);

        $synced = [];
        foreach ($validated['drafts'] as $draft) {
            $wo = WorkOrder::query()->findOrFail((int) $draft['work_order_id']);
            $log = $this->mechanicService->recordWorkLog($wo, $request->user(), $draft);
            $synced[] = [
                'client_draft_uuid' => $log->client_draft_uuid,
                'work_log_id' => $log->id,
                'log_type' => $log->log_type,
            ];
        }

        return $this->success([
            'synced_count' => count($synced),
            'items' => $synced,
        ], 'Sinkronisasi draft kerja mekanik berhasil diproses secara idempoten.');
    }
}
