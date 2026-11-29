<?php

namespace App\Services\Estimate;

use App\Enums\EstimateStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Estimate;
use App\Models\EstimateApprovalToken;
use App\Models\EstimateItem;
use App\Models\EstimateVersion;
use App\Models\MechanicWorkLog;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\WorkOrder\WorkOrderService;
use App\Services\WorkOrder\WorkOrderStateMachine;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EstimateService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly WorkOrderService $workOrderService,
        private readonly WorkOrderStateMachine $stateMachine,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Membuat estimasi awal (V1) atau revisi versi baru (V2, V3, dst.) tanpa pernah menimpa/menghapus versi sebelumnya.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRevise(WorkOrder $workOrder, array $data = []): EstimateVersion
    {
        return DB::transaction(function () use ($workOrder, $data): EstimateVersion {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if (in_array($lockedWo->status, [WorkOrderStatus::Completed->value, WorkOrderStatus::Cancelled->value], true)) {
                throw ValidationException::withMessages([
                    'work_order' => ['Tidak dapat membuat atau merevisi estimasi pada Work Order yang sudah selesai atau dibatalkan.'],
                ]);
            }

            $tenant = $this->tenantContext->tenant();
            $actor = $this->tenantContext->user();

            $estimate = Estimate::withoutGlobalScopes()
                ->where('work_order_id', $lockedWo->id)
                ->lockForUpdate()
                ->first();

            $isRevision = $estimate !== null;
            $previousVersionId = $estimate?->current_version_id;
            $approvedVersion = $estimate && $estimate->approved_version_id
                ? EstimateVersion::withoutGlobalScopes()->find($estimate->approved_version_id)
                : null;

            if ($isRevision && empty($data['revision_reason']) && $approvedVersion !== null) {
                $data['revision_reason'] = 'Penyesuaian pekerjaan / temuan servis tambahan.';
            }

            // Jika terdapat item tambahan baru di payload, tambahkan lebih dulu sebagai WorkOrderItem (is_approved = false)
            if (! empty($data['additional_items']) && is_array($data['additional_items'])) {
                foreach ($data['additional_items'] as $addItem) {
                    $this->workOrderService->addItem($lockedWo, $addItem);
                }
            }

            // Jika payload mengirim daftar 'items' eksplisit dan belum ada di work_order_items (mis. saat menyusun V1 via API)
            $explicitItems = isset($data['items']) && is_array($data['items']) ? $data['items'] : null;
            $woItemsToSnapshot = [];

            if ($explicitItems !== null && $explicitItems !== []) {
                foreach ($explicitItems as $rawItem) {
                    if (! empty($rawItem['work_order_item_id'])) {
                        $woItem = WorkOrderItem::withoutGlobalScopes()
                            ->where('work_order_id', $lockedWo->id)
                            ->findOrFail((int) $rawItem['work_order_item_id']);

                        $newQty = isset($rawItem['qty']) ? max(0.01, (float) $rawItem['qty']) : (float) $woItem->qty;
                        $newPrice = isset($rawItem['unit_price']) ? (float) $rawItem['unit_price'] : (float) $woItem->unit_price;
                        $newDiscount = isset($rawItem['discount_amount']) ? max(0, (float) $rawItem['discount_amount']) : (float) $woItem->discount_amount;
                        $grossLine = round($newQty * $newPrice, 2);

                        if ($newDiscount > $grossLine) {
                            throw ValidationException::withMessages([
                                'discount_amount' => ['Nominal diskon item tidak boleh melebihi harga kotor item pekerjaan.'],
                            ]);
                        }

                        $taxRate = isset($rawItem['tax_rate']) ? (float) $rawItem['tax_rate'] : (float) $woItem->tax_rate;
                        $netBeforeTax = round($grossLine - $newDiscount, 2);
                        $taxAmount = round($netBeforeTax * ($taxRate / 100), 2);
                        $lineSubtotal = round($netBeforeTax + $taxAmount, 2);

                        $priceOrQtyIncreased = $newPrice > (float) $woItem->unit_price || $newQty > (float) $woItem->qty || $lineSubtotal > (float) $woItem->subtotal;

                        if ($priceOrQtyIncreased || (float) $woItem->qty !== $newQty || (float) $woItem->unit_price !== $newPrice || (float) $woItem->discount_amount !== $newDiscount) {
                            $woItem->update([
                                'item_name' => $rawItem['item_name'] ?? $woItem->item_name,
                                'description' => array_key_exists('description', $rawItem) ? $rawItem['description'] : $woItem->description,
                                'qty' => $newQty,
                                'unit_price' => $newPrice,
                                'discount_amount' => $newDiscount,
                                'tax_rate' => $taxRate,
                                'tax_amount' => $taxAmount,
                                'subtotal' => $lineSubtotal,
                                'is_approved' => $priceOrQtyIncreased ? false : $woItem->is_approved,
                            ]);
                        }

                        $woItemsToSnapshot[] = $woItem->fresh();
                    } else {
                        $woItemsToSnapshot[] = $this->workOrderService->addItem($lockedWo, $rawItem);
                    }
                }
            } else {
                $woItemsToSnapshot = WorkOrderItem::withoutGlobalScopes()
                    ->where('work_order_id', $lockedWo->id)
                    ->where('work_status', '!=', 'cancelled')
                    ->orderBy('id')
                    ->get()
                    ->all();
            }

            if ($woItemsToSnapshot === []) {
                throw ValidationException::withMessages([
                    'items' => ['Estimasi wajib memuat minimal satu rincian jasa atau suku cadang aktif.'],
                ]);
            }

            if (! $estimate) {
                $estimate = Estimate::query()->create([
                    'tenant_id' => $lockedWo->tenant_id,
                    'branch_id' => $lockedWo->branch_id,
                    'work_order_id' => $lockedWo->id,
                    'customer_id' => $lockedWo->customer_id,
                    'fleet_company_id' => $lockedWo->fleet_company_id,
                    'vehicle_id' => $lockedWo->vehicle_id,
                    'estimate_number' => $this->sequenceService->nextNumber('EST', $lockedWo->branch_id),
                    'current_version_number' => 1,
                    'status' => EstimateStatus::Draft->value,
                    'created_by' => $actor->id,
                ]);
                $versionNumber = 1;
            } else {
                // Tandai versi sebelumnya yang masih draft/sent menjadi 'superseded' TANPA menimpa versi yang sudah approved/rejected!
                if ($previousVersionId) {
                    $prevVer = EstimateVersion::withoutGlobalScopes()->lockForUpdate()->find($previousVersionId);
                    if ($prevVer && in_array($prevVer->status, ['draft', 'sent'], true)) {
                        $prevVer->update(['status' => 'superseded']);
                    }
                }

                // Cabut token OTP lama yang belum dipakai agar pelanggan tidak menyetujui versi usang
                EstimateApprovalToken::withoutGlobalScopes()
                    ->where('estimate_id', $estimate->id)
                    ->whereNull('used_at')
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                $versionNumber = (int) $estimate->current_version_number + 1;
            }

            $subtotalServices = 0.0;
            $subtotalParts = 0.0;
            $additionalFees = 0.0;
            $itemDiscountSum = 0.0;
            $taxAmountSum = 0.0;
            $grandTotal = 0.0;
            $hasUnapprovedItems = false;

            $preparedItems = [];
            foreach ($woItemsToSnapshot as $idx => $woItem) {
                $gross = round((float) $woItem->qty * (float) $woItem->unit_price, 2);
                $disc = (float) $woItem->discount_amount;
                $netBeforeTax = round($gross - $disc, 2);

                if ($woItem->item_type === 'service') {
                    $subtotalServices = round($subtotalServices + $netBeforeTax, 2);
                } elseif ($woItem->item_type === 'sparepart') {
                    $subtotalParts = round($subtotalParts + $netBeforeTax, 2);
                } else {
                    $additionalFees = round($additionalFees + $netBeforeTax, 2);
                }

                $itemDiscountSum = round($itemDiscountSum + $disc, 2);
                $taxAmountSum = round($taxAmountSum + (float) $woItem->tax_amount, 2);
                $grandTotal = round($grandTotal + (float) $woItem->subtotal, 2);

                $approvalStatus = $woItem->is_approved ? 'approved' : 'pending';
                if ($approvalStatus !== 'approved') {
                    $hasUnapprovedItems = true;
                }

                $preparedItems[] = [
                    'work_order_item_id' => $woItem->id,
                    'item_type' => $woItem->item_type,
                    'source_item_id' => $woItem->source_item_id,
                    'item_code_snapshot' => $woItem->item_code_snapshot,
                    'item_name' => $woItem->item_name,
                    'description' => $woItem->description,
                    'qty' => (float) $woItem->qty,
                    'unit_price' => (float) $woItem->unit_price,
                    'discount_amount' => $disc,
                    'tax_rate' => (float) $woItem->tax_rate,
                    'tax_amount' => (float) $woItem->tax_amount,
                    'subtotal' => (float) $woItem->subtotal,
                    'is_additional' => (bool) $woItem->is_additional,
                    'approval_status' => $approvalStatus,
                    'sort_order' => $idx + 1,
                ];
            }

            $previousApprovedTotal = $approvedVersion ? (float) $approvedVersion->grand_total : 0.0;
            // Aturan Bisnis Wajib #2: Perubahan harga / pekerjaan tambahan yang menaikkan total atau memuat item belum disetujui WAJIB persetujuan baru!
            $requiresNewApproval = ($approvedVersion === null)
                || ($grandTotal > $previousApprovedTotal)
                || $hasUnapprovedItems;

            $version = EstimateVersion::query()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'estimate_id' => $estimate->id,
                'work_order_id' => $lockedWo->id,
                'previous_version_id' => $previousVersionId,
                'version_number' => $versionNumber,
                'version_code' => 'V'.$versionNumber,
                'status' => 'draft',
                'subtotal_services' => $subtotalServices,
                'subtotal_parts' => $subtotalParts,
                'additional_fees' => $additionalFees,
                'discount_amount' => $itemDiscountSum,
                'tax_rate' => (float) ($tenant?->tax_percentage ?? 11.0),
                'tax_amount' => $taxAmountSum,
                'grand_total' => $grandTotal,
                'previous_approved_total' => $previousApprovedTotal,
                'requires_new_approval' => $requiresNewApproval,
                'revision_reason' => $data['revision_reason'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'valid_until' => ! empty($data['valid_until']) ? now()->parse($data['valid_until']) : now()->addDays(7),
                'created_by' => $actor->id,
            ]);

            foreach ($preparedItems as $pItem) {
                EstimateItem::query()->create(array_merge($pItem, [
                    'tenant_id' => $lockedWo->tenant_id,
                    'branch_id' => $lockedWo->branch_id,
                    'estimate_id' => $estimate->id,
                    'estimate_version_id' => $version->id,
                ]));
            }

            $estimate->update([
                'current_version_number' => $versionNumber,
                'current_version_id' => $version->id,
                'status' => $requiresNewApproval ? EstimateStatus::Draft->value : EstimateStatus::Approved->value,
                'approved_version_id' => $requiresNewApproval ? $estimate->approved_version_id : $version->id,
            ]);

            $this->auditLogger->log(
                action: $isRevision ? 'estimate.version_revised' : 'estimate.created',
                module: 'estimates',
                entity: $version,
                newValues: [
                    'estimate_number' => $estimate->estimate_number,
                    'version_code' => $version->version_code,
                    'grand_total' => $version->grand_total,
                    'requires_new_approval' => $requiresNewApproval,
                ],
                branchId: $lockedWo->branch_id,
            );

            $sendNow = array_key_exists('send_now', $data) ? (bool) $data['send_now'] : true;
            if ($sendNow && $requiresNewApproval) {
                return $this->sendVersion($version);
            }

            return $version->load(['items', 'estimate']);
        });
    }

    /**
     * Mengirim versi estimasi ke pelanggan/armada dan mengunci Work Order ke status Menunggu Persetujuan.
     */
    public function sendVersion(EstimateVersion $version): EstimateVersion
    {
        return DB::transaction(function () use ($version): EstimateVersion {
            $lockedVer = EstimateVersion::withoutGlobalScopes()->lockForUpdate()->findOrFail($version->id);
            $lockedEst = Estimate::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedVer->estimate_id);
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedVer->work_order_id);

            if ((int) $lockedEst->current_version_id !== (int) $lockedVer->id) {
                throw ValidationException::withMessages([
                    'version' => ['Hanya versi estimasi terbaru yang dapat dikirim untuk persetujuan.'],
                ]);
            }

            if (in_array($lockedVer->status, ['approved', 'superseded'], true)) {
                throw ValidationException::withMessages([
                    'version' => ['Versi estimasi ini tidak dapat dikirim ulang karena sudah disetujui atau digantikan versi baru.'],
                ]);
            }

            $actor = $this->tenantContext->user();

            $lockedVer->update([
                'status' => 'sent',
                'sent_at' => now(),
                'sent_by' => $actor?->id,
            ]);

            $lockedEst->update([
                'status' => EstimateStatus::WaitingApproval->value,
            ]);

            // Kunci pengerjaan WO hingga estimasi terbaru disetujui (Aturan Wajib #1 & #2)
            $lockedWo->update([
                'has_approved_estimate' => false,
            ]);

            if (in_array($lockedWo->status, [
                WorkOrderStatus::CheckedIn->value,
                WorkOrderStatus::InProgress->value,
                WorkOrderStatus::WaitingParts->value,
            ], true)) {
                $this->stateMachine->transition(
                    $lockedWo,
                    WorkOrderStatus::WaitingApproval,
                    "Menunggu persetujuan estimasi {$lockedEst->estimate_number} ({$lockedVer->version_code}).",
                    EstimateVersion::class,
                    $lockedVer->id
                );
            }

            $this->auditLogger->log(
                action: 'estimate.sent_for_approval',
                module: 'estimates',
                entity: $lockedVer,
                newValues: [
                    'estimate_number' => $lockedEst->estimate_number,
                    'version_code' => $lockedVer->version_code,
                    'wo_number' => $lockedWo->wo_number,
                    'grand_total' => $lockedVer->grand_total,
                ],
                branchId: $lockedEst->branch_id,
            );

            return $lockedVer->fresh(['items', 'estimate']);
        });
    }

    /**
     * Mengonversi temuan tambahan dari mekanik (mechanic_work_logs) menjadi revisi estimasi baru secara terkendali oleh Service Advisor.
     *
     * @param  array<string, mixed>  $overrideData
     */
    public function convertMechanicFindingToRevision(MechanicWorkLog $findingLog, array $overrideData = []): EstimateVersion
    {
        return DB::transaction(function () use ($findingLog, $overrideData): EstimateVersion {
            $lockedLog = MechanicWorkLog::withoutGlobalScopes()->lockForUpdate()->findOrFail($findingLog->id);

            if ($lockedLog->log_type !== 'additional_finding') {
                throw ValidationException::withMessages([
                    'finding' => ['Hanya log bertipe temuan pekerjaan tambahan yang dapat dikonversi menjadi revisi estimasi.'],
                ]);
            }

            if ($lockedLog->followup_status === 'converted_to_estimate') {
                throw ValidationException::withMessages([
                    'finding' => ['Temuan mekanik ini sudah pernah dikonversi menjadi revisi estimasi.'],
                ]);
            }

            $workOrder = WorkOrder::withoutGlobalScopes()->findOrFail($lockedLog->work_order_id);
            $additionalItems = $overrideData['additional_items'] ?? ($lockedLog->requested_items_payload ?? []);

            if ($additionalItems === []) {
                throw ValidationException::withMessages([
                    'additional_items' => ['Rincian harga & item temuan tambahan wajib dilengkapi oleh Service Advisor.'],
                ]);
            }

            $version = $this->createOrRevise($workOrder, [
                'additional_items' => $additionalItems,
                'revision_reason' => $overrideData['revision_reason'] ?? ('Temuan tambahan mekanik: '.($lockedLog->notes ?: 'Pemeriksaan teknis')),
                'customer_notes' => $overrideData['customer_notes'] ?? $lockedLog->notes,
                'send_now' => $overrideData['send_now'] ?? true,
            ]);

            $lockedLog->update([
                'followup_status' => 'converted_to_estimate',
                'reviewed_by' => $this->tenantContext->user()?->id,
                'reviewed_at' => now(),
                'converted_estimate_version_id' => $version->id,
            ]);

            return $version;
        });
    }
}
