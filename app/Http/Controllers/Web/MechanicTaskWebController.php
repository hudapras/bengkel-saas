<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\MechanicAssignment;
use App\Models\WorkOrder;
use App\Services\Mechanic\MechanicService;
use App\Support\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MechanicTaskWebController extends Controller
{
    public function __construct(
        private readonly MechanicService $mechanicService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', MechanicAssignment::class);
        $user = $request->user();

        $query = MechanicAssignment::query()
            ->with(['workOrder.vehicle', 'workOrder.customer', 'workOrder.branch', 'mechanic', 'workOrderItem']);

        if ($user->isPureMechanic()) {
            $query->where('mechanic_id', $user->id);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $assignments = $query->latest('id')->paginate(15)->withQueryString();

        return view('mechanics.index', compact('assignments'));
    }

    public function assign(Request $request, WorkOrder $workOrder): RedirectResponse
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

        return redirect()
            ->route('work-orders.show', [$workOrder, 'tab' => 'mekanik'])
            ->with('status', "Mekanik {$assignment->mechanic?->name} berhasil ditugaskan pada Work Order.");
    }

    public function storeLog(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        if (! $request->user()->hasPermissionTo('mechanic_tasks.execute')) {
            abort(403, 'Anda tidak memiliki hak eksekusi tugas mekanik.');
        }

        $validated = $request->validate([
            'mechanic_assignment_id' => ['nullable', 'integer'],
            'work_order_item_id' => ['nullable', 'integer'],
            'log_type' => ['required', Rule::in(['start', 'pause', 'resume', 'complete', 'progress_note', 'additional_finding', 'part_request', 'checklist'])],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'finding_item_name' => ['nullable', 'string', 'max:180'],
            'finding_item_type' => ['nullable', Rule::in(['service', 'sparepart', 'additional_fee'])],
            'finding_qty' => ['nullable', 'numeric', 'min:0.01'],
            'finding_unit_price' => ['nullable', 'numeric', 'min:0'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (! empty($validated['finding_item_name'])) {
            $validated['requested_items_payload'] = [[
                'item_type' => $validated['finding_item_type'] ?? 'service',
                'item_name' => $validated['finding_item_name'],
                'qty' => (float) ($validated['finding_qty'] ?? 1),
                'unit_price' => (float) ($validated['finding_unit_price'] ?? 0),
            ]];
        }

        $this->mechanicService->recordWorkLog(
            workOrder: $workOrder,
            actor: $request->user(),
            data: $validated,
            photo: $request->file('photo'),
        );

        return back()->with('status', 'Catatan aktivitas pengerjaan mekanik berhasil disimpan.');
    }
}
