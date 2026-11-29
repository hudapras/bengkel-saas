<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\WorkOrder;
use App\Services\QualityControl\QualityControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QualityControlApiController extends ApiController
{
    public function __construct(
        private readonly QualityControlService $qcService,
    ) {}

    public function byWorkOrder(WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        $items = $workOrder->qualityControls()->with(['items.photoFile', 'photoFile', 'inspector'])->get();

        return $this->success([
            'qc_required' => $this->qcService->isQcRequiredForWorkOrder($workOrder),
            'checklist_template' => $this->qcService->resolveChecklistTemplateForWorkOrder($workOrder),
            'history' => $items,
        ], 'Riwayat Quality Control berhasil dimuat.');
    }

    public function store(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless(
            $request->user()->hasPermissionTo('qc.execute') && $request->user()->canAccessBranch($workOrder->branch_id),
            403
        );

        $validated = $request->validate([
            'result' => ['required', Rule::in(['passed', 'failed_rework'])],
            'road_test_done' => ['nullable', 'boolean'],
            'odometer_out' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'auto_ready_for_pickup' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_name' => ['required', 'string', 'max:180'],
            'items.*.status' => ['required', Rule::in(['pass', 'fail', 'na'])],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $itemPhotos = [];
        foreach (array_keys($validated['items']) as $idx) {
            if ($request->hasFile("items.{$idx}.photo")) {
                $itemPhotos[$idx] = $request->file("items.{$idx}.photo");
            }
        }

        $qc = $this->qcService->recordInspection($workOrder, $validated, $request->file('photo'), $itemPhotos);

        return $this->success($qc, 'Hasil pemeriksaan Quality Control berhasil dicatat.', 201);
    }

    public function handover(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless(
            $request->user()->hasPermissionTo('work_orders.handover') && $request->user()->canAccessBranch($workOrder->branch_id),
            403
        );

        $validated = $request->validate([
            'receiver_name' => ['required', 'string', 'max:120'],
            'odometer_out' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'complete_work_order' => ['nullable', 'boolean'],
        ]);

        $updated = $this->qcService->recordHandover($workOrder, $validated);

        return $this->success($updated, 'Serah terima kendaraan berhasil dicatat dan Work Order telah diselesaikan.');
    }
}
