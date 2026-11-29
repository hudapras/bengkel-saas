<?php

namespace App\Http\Controllers\Web;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrder\StoreWorkOrderItemRequest;
use App\Models\Sparepart;
use App\Models\User;
use App\Models\VehicleService as CatalogServiceModel;
use App\Models\WorkOrder;
use App\Services\QualityControl\QualityControlService;
use App\Services\WorkOrder\WorkOrderService;
use App\Services\WorkOrder\WorkOrderStateMachine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkOrderWebController extends Controller
{
    public function __construct(
        private readonly WorkOrderService $workOrderService,
        private readonly WorkOrderStateMachine $stateMachine,
        private readonly QualityControlService $qcService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', WorkOrder::class);
        $user = $request->user();

        $query = WorkOrder::query()->with(['customer', 'vehicle.vehicleType', 'branch', 'serviceAdvisor']);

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

        $workOrders = $query->latest('id')->paginate(15)->withQueryString();

        return view('work-orders.index', compact('workOrders'));
    }

    public function show(WorkOrder $workOrder): View
    {
        $this->authorize('view', $workOrder);

        $workOrder->load([
            'customer',
            'fleetCompany',
            'vehicle.vehicleType',
            'branch',
            'booking.payments',
            'checkin.inspection.items',
            'checkin.photos.tenantFile',
            'checkin.odometerReading',
            'serviceAdvisor',
            'creator',
            'handoverOfficer',
            'items.mechanic',
            'estimate.versions.items',
            'estimate.approvals',
            'mechanicAssignments.mechanic',
            'mechanicAssignments.workOrderItem',
            'mechanicWorkLogs.mechanic',
            'mechanicWorkLogs.workOrderItem',
            'mechanicWorkLogs.photoFile',
            'stockReservations.sparepart',
            'qualityControls.items.photoFile',
            'qualityControls.photoFile',
            'qualityControls.inspector',
            'latestQualityControl.items',
            'invoices.items',
            'invoices.dpAllocations.bookingPayment',
            'invoices.payments',
            'activeInvoice',
            'statusHistories.changer',
        ]);

        $allowedNextStatuses = $this->stateMachine->allowedNextStatuses($workOrder);
        $serviceCatalog = CatalogServiceModel::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $availableMechanics = User::query()
            ->forCurrentTenant()
            ->where('status', 'active')
            ->whereHas('roles', fn ($rq) => $rq->where('slug', 'mechanic'))
            ->whereHas('branches', fn ($bq) => $bq->where('branches.id', $workOrder->branch_id))
            ->orderBy('name')
            ->get();

        $availableSpareparts = Sparepart::query()
            ->where('is_active', true)
            ->with(['branchInventories' => fn ($iq) => $iq->where('branch_id', $workOrder->branch_id)])
            ->orderBy('name')
            ->get();

        $qcChecklistTemplate = $this->qcService->resolveChecklistTemplateForWorkOrder($workOrder);
        $qcRequired = $this->qcService->isQcRequiredForWorkOrder($workOrder);

        return view('work-orders.show', compact('workOrder', 'allowedNextStatuses', 'serviceCatalog', 'availableMechanics', 'availableSpareparts', 'qcChecklistTemplate', 'qcRequired'));
    }

    public function transition(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('transition', $workOrder);

        $validStatuses = array_map(fn (WorkOrderStatus $s) => $s->value, WorkOrderStatus::cases());
        $validated = $request->validate([
            'status' => ['required', Rule::in($validStatuses)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->stateMachine->transition(
            $workOrder,
            $validated['status'],
            $validated['notes'] ?? null
        );

        return back()->with('status', "Status Work Order {$updated->wo_number} beralih menjadi {$updated->statusEnum()->label()}.");
    }

    public function storeItem(StoreWorkOrderItemRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('update', $workOrder);

        $this->workOrderService->addItem($workOrder, $request->validated());

        return back()->with('status', 'Item pekerjaan berhasil ditambahkan ke Work Order (harga tersimpan sebagai snapshot).');
    }
}
