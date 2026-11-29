<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WorkOrderStatus;
use App\Http\Requests\WorkOrder\StoreWorkOrderItemRequest;
use App\Http\Resources\WorkOrderResource;
use App\Models\WorkOrder;
use App\Services\WorkOrder\WorkOrderService;
use App\Services\WorkOrder\WorkOrderStateMachine;
use App\Support\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkOrderApiController extends ApiController
{
    public function __construct(
        private readonly WorkOrderService $workOrderService,
        private readonly WorkOrderStateMachine $stateMachine,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', WorkOrder::class);
        $user = $request->user();

        $query = WorkOrder::query()->with(['customer', 'vehicle']);
        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where('fleet_company_id', $user->fleet_company_id ?? 0);
        } elseif ($user->isPureMechanic()) {
            $query->where(function ($mq) use ($user): void {
                $mq->whereHas('mechanicAssignments', fn ($aq) => $aq->where('mechanic_id', $user->id)->where('status', '!=', 'cancelled'))
                    ->orWhereHas('items', fn ($iq) => $iq->where('mechanic_id', $user->id));
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('wo_number', 'like', "%{$search}%")
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number', 'like', "%{$search}%"))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(WorkOrderResource::collection($paginator), $paginator, 'Daftar Work Order berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', WorkOrder::class);

        $validated = $request->validate([
            'booking_id' => ['nullable', 'integer', TenantRule::exists('bookings', 'id')],
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches', 'id')],
            'customer_id' => ['required_without:booking_id', 'nullable', 'integer', TenantRule::exists('customers', 'id')],
            'vehicle_id' => ['required_without:booking_id', 'nullable', 'integer', TenantRule::exists('vehicles', 'id')],
            'odometer' => ['nullable', 'integer', 'min:0'],
            'complaint' => ['required_without:booking_id', 'nullable', 'string', 'max:2000'],
            'advisor_notes' => ['nullable', 'string', 'max:2000'],
            'target_completion_at' => ['nullable', 'date'],
        ]);

        $wo = $this->workOrderService->createWorkOrder($validated);

        return $this->success(new WorkOrderResource($wo), 'Work Order berhasil dibuat.', 201);
    }

    public function show(WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        return $this->success(
            new WorkOrderResource($workOrder->load(['customer', 'vehicle', 'items', 'statusHistories'])),
            'Detail Work Order berhasil dimuat.'
        );
    }

    public function transition(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('transition', $workOrder);

        $validStatuses = array_map(fn (WorkOrderStatus $s) => $s->value, WorkOrderStatus::cases());
        $validated = $request->validate([
            'status' => ['required', Rule::in($validStatuses)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->stateMachine->transition($workOrder, $validated['status'], $validated['notes'] ?? null);

        return $this->success(
            new WorkOrderResource($updated->load(['items', 'statusHistories'])),
            'Status Work Order berhasil diperbarui.'
        );
    }

    public function addItem(StoreWorkOrderItemRequest $request, ?WorkOrder $workOrder = null): JsonResponse
    {
        $targetWo = $workOrder ?? WorkOrder::query()->findOrFail((int) $request->input('work_order_id'));
        $this->authorize('update', $targetWo);

        $item = $this->workOrderService->addItem($targetWo, $request->validated());

        return $this->success([
            'id' => $item->id,
            'uuid' => $item->uuid,
            'item_name' => $item->item_name,
            'unit_price' => (float) $item->unit_price,
            'subtotal' => (float) $item->subtotal,
        ], 'Item pekerjaan berhasil ditambahkan ke Work Order.', 201);
    }
}
