<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use App\Services\QualityControl\QualityControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QualityControlWebController extends Controller
{
    public function __construct(
        private readonly QualityControlService $qcService,
    ) {}

    public function store(Request $request, WorkOrder $workOrder): RedirectResponse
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

        $msg = $qc->result === 'passed'
            ? "Quality Control {$qc->qc_number} LULUS. Kendaraan kini berstatus Siap Diambil dan notifikasi telah disiapkan."
            : "Quality Control {$qc->qc_number} meminta perbaikan ulang (Rework). Status WO dikembalikan ke Dikerjakan.";

        return redirect()->route('work-orders.show', ['workOrder' => $workOrder->id, 'tab' => 'qc'])->with('status', $msg);
    }

    public function handover(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        abort_unless(
            $request->user()->hasPermissionTo('work_orders.handover') && $request->user()->canAccessBranch($workOrder->branch_id),
            403
        );

        $validated = $request->validate([
            'receiver_name' => ['required', 'string', 'max:120'],
            'odometer_out' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->qcService->recordHandover($workOrder, $validated);

        return redirect()->route('work-orders.show', ['workOrder' => $updated->id, 'tab' => 'overview'])
            ->with('status', "Serah terima kendaraan {$updated->wo_number} berhasil dicatat dan Work Order telah resmi SELESAI.");
    }
}
