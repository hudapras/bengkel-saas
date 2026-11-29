<?php

namespace App\Services\Warranty;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\FleetUser;
use App\Models\ServiceWarranty;
use App\Models\Sparepart;
use App\Models\TenantWarrantySetting;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Models\WorkOrderStatusHistory;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceWarrantyService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getOrCreateSettings(?int $tenantId = null): TenantWarrantySetting
    {
        $resolvedTenantId = $tenantId ?? (int) $this->tenantContext->tenantId();

        return TenantWarrantySetting::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $resolvedTenantId],
            [
                'is_enabled' => true,
                'default_duration_days' => 30,
                'default_km_limit' => 1000,
                // ATURAN #1: Tidak mengarang syarat hukum yang belum disetujui pemilik bengkel!
                'coverage_terms' => null,
                'exclusions_notes' => null,
                'auto_issue_on_wo_complete' => false,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(User $actor, array $data): TenantWarrantySetting
    {
        if (! $actor->isOwner() && ! $actor->hasRole('manager')) {
            throw new AuthorizationException('Hanya Pemilik Bengkel atau Manager yang dapat mengubah kebijakan garansi servis.');
        }

        return DB::transaction(function () use ($actor, $data): TenantWarrantySetting {
            $settings = $this->getOrCreateSettings($actor->tenant_id);
            $old = $settings->only(['is_enabled', 'default_duration_days', 'default_km_limit', 'coverage_terms', 'exclusions_notes', 'auto_issue_on_wo_complete']);

            $settings->update([
                'is_enabled' => array_key_exists('is_enabled', $data) ? (bool) $data['is_enabled'] : $settings->is_enabled,
                'default_duration_days' => isset($data['default_duration_days']) ? max(1, (int) $data['default_duration_days']) : $settings->default_duration_days,
                'default_km_limit' => array_key_exists('default_km_limit', $data)
                    ? ($data['default_km_limit'] !== null && $data['default_km_limit'] !== '' ? max(1, (int) $data['default_km_limit']) : null)
                    : $settings->default_km_limit,
                'coverage_terms' => array_key_exists('coverage_terms', $data) ? $data['coverage_terms'] : $settings->coverage_terms,
                'exclusions_notes' => array_key_exists('exclusions_notes', $data) ? $data['exclusions_notes'] : $settings->exclusions_notes,
                'auto_issue_on_wo_complete' => array_key_exists('auto_issue_on_wo_complete', $data) ? (bool) $data['auto_issue_on_wo_complete'] : $settings->auto_issue_on_wo_complete,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log(
                action: 'warranty.policy_updated',
                module: 'warranties',
                entity: $settings,
                oldValues: $old,
                newValues: $settings->only(['is_enabled', 'default_duration_days', 'default_km_limit', 'coverage_terms', 'exclusions_notes', 'auto_issue_on_wo_complete']),
            );

            return $settings->fresh();
        });
    }

    /**
     * Menerbitkan sertifikat/data garansi untuk suatu Work Order servis.
     *
     * @param  array<string, mixed>  $data
     */
    public function issueForWorkOrder(?User $actor, WorkOrder $workOrder, array $data = []): ServiceWarranty
    {
        return DB::transaction(function () use ($actor, $workOrder, $data): ServiceWarranty {
            $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($workOrder->id);

            if ($lockedWo->status === WorkOrderStatus::Cancelled->value) {
                throw ValidationException::withMessages([
                    'work_order' => ['Tidak dapat menerbitkan garansi untuk Work Order yang dibatalkan.'],
                ]);
            }

            if ($lockedWo->is_warranty_rework) {
                throw ValidationException::withMessages([
                    'work_order' => ['Work Order perbaikan ulang klaim garansi tetap mengacu pada masa garansi Work Order asal.'],
                ]);
            }

            $existing = ServiceWarranty::withoutGlobalScopes()->where('work_order_id', $lockedWo->id)->first();
            if ($existing) {
                return $existing->load(['workOrder', 'vehicle', 'customer', 'claims']);
            }

            $settings = $this->getOrCreateSettings($lockedWo->tenant_id);
            if (! $settings->is_enabled && empty($data['force_issue'])) {
                throw ValidationException::withMessages([
                    'warranty' => ['Kebijakan garansi servis sedang dinonaktifkan pada pengaturan bengkel.'],
                ]);
            }

            $durationDays = isset($data['duration_days']) && (int) $data['duration_days'] > 0
                ? (int) $data['duration_days']
                : (int) $settings->default_duration_days;

            $kmLimit = array_key_exists('km_limit', $data)
                ? ($data['km_limit'] !== null && $data['km_limit'] !== '' && (int) $data['km_limit'] > 0 ? (int) $data['km_limit'] : null)
                : ($settings->default_km_limit !== null && (int) $settings->default_km_limit > 0 ? (int) $settings->default_km_limit : null);

            $startDate = ! empty($data['start_date'])
                ? Carbon::parse((string) $data['start_date'])->startOfDay()
                : ($lockedWo->completed_at ? Carbon::parse($lockedWo->completed_at)->startOfDay() : Carbon::today());
            $endDate = $startDate->copy()->addDays($durationDays);

            $actualOdo = max((int) ($lockedWo->odometer_out ?? 0), (int) ($lockedWo->odometer ?? 0));
            $startOdometer = $actualOdo > 0 ? $actualOdo : null;
            $maxOdometer = ($startOdometer !== null && $kmLimit !== null) ? ($startOdometer + $kmLimit) : null;

            $itemsQuery = WorkOrderItem::withoutGlobalScopes()
                ->where('work_order_id', $lockedWo->id)
                ->where('work_status', '!=', 'cancelled');

            if (! empty($data['covered_work_order_item_ids']) && is_array($data['covered_work_order_item_ids'])) {
                $itemsQuery->whereIn('id', array_map('intval', $data['covered_work_order_item_ids']));
            } else {
                $itemsQuery->where('is_approved', true);
            }

            $coveredItems = $itemsQuery->orderBy('id')->get()->map(fn (WorkOrderItem $it) => [
                'work_order_item_id' => $it->id,
                'item_type' => $it->item_type,
                'item_code' => $it->item_code_snapshot,
                'item_name' => $it->item_name,
                'qty' => (float) $it->qty,
            ])->values()->all();

            if ($coveredItems === []) {
                throw ValidationException::withMessages([
                    'covered_items' => ['Work Order harus memiliki minimal satu item jasa atau suku cadang sah yang tercakup garansi.'],
                ]);
            }

            $warrantyNumber = $this->sequenceService->nextNumber('WRN', $lockedWo->branch_id, 'WRN');

            $warranty = ServiceWarranty::withoutGlobalScopes()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'vehicle_id' => $lockedWo->vehicle_id,
                'customer_id' => $lockedWo->customer_id,
                'fleet_company_id' => $lockedWo->fleet_company_id,
                'warranty_number' => $warrantyNumber,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'start_odometer' => $startOdometer,
                'max_odometer' => $maxOdometer,
                'covered_items_snapshot' => $coveredItems,
                'terms_notes' => $data['terms_notes'] ?? $settings->coverage_terms,
                'exclusions_notes' => $data['exclusions_notes'] ?? $settings->exclusions_notes,
                'status' => 'active',
                'issued_by' => $actor?->id ?? $this->tenantContext->user()?->id,
            ]);

            $this->auditLogger->log(
                action: 'warranty.issued',
                module: 'warranties',
                entity: $warranty,
                newValues: [
                    'warranty_number' => $warranty->warranty_number,
                    'wo_number' => $lockedWo->wo_number,
                    'start_date' => $warranty->start_date?->toDateString(),
                    'end_date' => $warranty->end_date?->toDateString(),
                    'max_odometer' => $warranty->max_odometer,
                ],
                branchId: $lockedWo->branch_id,
            );

            return $warranty->load(['workOrder', 'vehicle', 'customer', 'claims']);
        });
    }

    public function autoIssueIfConfigured(WorkOrder $completedWo): ?ServiceWarranty
    {
        if ($completedWo->is_warranty_rework) {
            return null;
        }

        $settings = $this->getOrCreateSettings($completedWo->tenant_id);
        if (! $settings->is_enabled || ! $settings->auto_issue_on_wo_complete) {
            return null;
        }

        return $this->issueForWorkOrder($this->tenantContext->user(), $completedWo);
    }

    /**
     * Pengajuan klaim garansi oleh pelanggan, PIC Armada, atau staf bengkel dengan validasi masa aktif & batas kilometer.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitClaim(User $actor, ServiceWarranty $warranty, array $data): WarrantyClaim
    {
        $this->assertCanViewOrSubmitWarranty($actor, $warranty);

        return DB::transaction(function () use ($actor, $warranty, $data): WarrantyClaim {
            $lockedWarranty = ServiceWarranty::withoutGlobalScopes()->lockForUpdate()->findOrFail($warranty->id);

            if ($lockedWarranty->status === 'voided') {
                throw ValidationException::withMessages([
                    'warranty' => ['Garansi ini telah dibatalkan (void) dan tidak dapat diklaim.'],
                ]);
            }

            if ($lockedWarranty->end_date && Carbon::today()->gt(Carbon::parse($lockedWarranty->end_date)->startOfDay())) {
                if ($lockedWarranty->status === 'active') {
                    $lockedWarranty->update(['status' => 'expired']);
                }

                throw ValidationException::withMessages([
                    'warranty' => ['Masa berlaku garansi servis telah berakhir pada '.Carbon::parse($lockedWarranty->end_date)->format('d/m/Y').'.'],
                ]);
            }

            $claimedOdometer = isset($data['claimed_odometer']) && $data['claimed_odometer'] !== '' && $data['claimed_odometer'] !== null
                ? (int) $data['claimed_odometer']
                : null;

            if ($lockedWarranty->max_odometer !== null && $claimedOdometer !== null && $claimedOdometer > (int) $lockedWarranty->max_odometer) {
                throw ValidationException::withMessages([
                    'claimed_odometer' => ["Odometer saat klaim ({$claimedOdometer} km) telah melampaui batas maksimum kilometer garansi ({$lockedWarranty->max_odometer} km)."],
                ]);
            }

            $claimNumber = $this->sequenceService->nextNumber('WCL', $lockedWarranty->branch_id, 'WCL');

            $claim = WarrantyClaim::withoutGlobalScopes()->create([
                'tenant_id' => $lockedWarranty->tenant_id,
                'branch_id' => $lockedWarranty->branch_id,
                'service_warranty_id' => $lockedWarranty->id,
                'origin_work_order_id' => $lockedWarranty->work_order_id,
                'vehicle_id' => $lockedWarranty->vehicle_id,
                'customer_id' => $lockedWarranty->customer_id,
                'claim_number' => $claimNumber,
                'submitted_by' => $actor->id,
                'customer_complaint' => trim((string) $data['customer_complaint']),
                'claimed_odometer' => $claimedOdometer,
                'status' => 'submitted',
            ]);

            $this->auditLogger->log(
                action: 'warranty.claim_submitted',
                module: 'warranties',
                entity: $claim,
                newValues: [
                    'claim_number' => $claim->claim_number,
                    'warranty_number' => $lockedWarranty->warranty_number,
                    'origin_work_order_id' => $claim->origin_work_order_id,
                    'claimed_odometer' => $claim->claimed_odometer,
                ],
                branchId: $lockedWarranty->branch_id,
            );

            return $claim->load(['warranty', 'originWorkOrder', 'vehicle', 'customer']);
        });
    }

    /**
     * Pemeriksaan teknis klaim garansi oleh bengkel.
     *
     * @param  array<string, mixed>  $data
     */
    public function inspectClaim(User $actor, WarrantyClaim $claim, array $data): WarrantyClaim
    {
        if ((int) $actor->tenant_id !== (int) $claim->tenant_id || $actor->isCustomer() || $actor->isFleetManager() || ! $actor->canAccessBranch($claim->branch_id)) {
            throw new AuthorizationException('Anda tidak berwenang melakukan pemeriksaan teknis klaim garansi pada cabang ini.');
        }

        return DB::transaction(function () use ($actor, $claim, $data): WarrantyClaim {
            $locked = WarrantyClaim::withoutGlobalScopes()->lockForUpdate()->findOrFail($claim->id);

            if (! in_array($locked->status, ['submitted', 'under_inspection'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Hanya klaim berstatus Diajukan atau Dalam Pemeriksaan yang dapat diperbarui catatan inspeksinya.'],
                ]);
            }

            $locked->update([
                'inspection_notes' => trim((string) $data['inspection_notes']),
                'inspected_by' => $actor->id,
                'inspected_at' => now(),
                'status' => 'under_inspection',
            ]);

            $this->auditLogger->log(
                action: 'warranty.claim_inspected',
                module: 'warranties',
                entity: $locked,
                newValues: [
                    'claim_number' => $locked->claim_number,
                    'inspection_notes' => $locked->inspection_notes,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->fresh(['warranty', 'originWorkOrder', 'inspector']);
        });
    }

    /**
     * Keputusan persetujuan atau penolakan klaim garansi oleh manajemen bengkel.
     * ATURAN #2: Klaim garansi yang ditolak WAJIB memiliki alasan penolakan!
     *
     * @param  array<string, mixed>  $data
     */
    public function decideClaim(User $actor, WarrantyClaim $claim, array $data): WarrantyClaim
    {
        if ((int) $actor->tenant_id !== (int) $claim->tenant_id || (! $actor->isOwner() && ! $actor->hasRole('manager')) || ! $actor->canAccessBranch($claim->branch_id)) {
            throw new AuthorizationException('Persetujuan atau penolakan klaim garansi hanya dapat diputuskan oleh Pemilik Bengkel atau Manager Cabang.');
        }

        $decision = (string) ($data['decision'] ?? '');
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => ['Keputusan klaim harus berupa approved (disetujui) atau rejected (ditolak).'],
            ]);
        }

        $rejectionReason = isset($data['rejection_reason']) ? trim((string) $data['rejection_reason']) : '';
        if ($decision === 'rejected' && $rejectionReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => ['Klaim garansi yang ditolak wajib mencantumkan alasan penolakan yang jelas.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $claim, $decision, $rejectionReason, $data): WarrantyClaim {
            $locked = WarrantyClaim::withoutGlobalScopes()->lockForUpdate()->findOrFail($claim->id);

            if (! in_array($locked->status, ['submitted', 'under_inspection'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Klaim garansi ini sudah memiliki keputusan final dan tidak dapat diputus ulang.'],
                ]);
            }

            $locked->update([
                'status' => $decision,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'rejection_reason' => $decision === 'rejected' ? $rejectionReason : null,
                'resolution_notes' => $data['resolution_notes'] ?? $locked->resolution_notes,
            ]);

            if ($decision === 'approved') {
                ServiceWarranty::withoutGlobalScopes()->whereKey($locked->service_warranty_id)->update([
                    'status' => 'claimed',
                ]);
            }

            $this->auditLogger->log(
                action: $decision === 'approved' ? 'warranty.claim_approved' : 'warranty.claim_rejected',
                module: 'warranties',
                entity: $locked,
                newValues: [
                    'claim_number' => $locked->claim_number,
                    'decision' => $decision,
                    'rejection_reason' => $locked->rejection_reason,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->fresh(['warranty', 'originWorkOrder', 'decider']);
        });
    }

    /**
     * Membuat Work Order perbaikan ulang (Rework WO) dari klaim garansi yang telah disetujui.
     * ATURAN #3: Terhubung ke Work Order asal (origin_work_order_id).
     * ATURAN #4: Tidak membebani pelanggan tanpa persetujuan baru (item garansi bersaldo Rp 0 bagi pelanggan).
     * ATURAN #5: Biaya rework internal tercatat terpisah pada internal_rework_cost dan tidak menggandakan pendapatan.
     *
     * @param  array<string, mixed>  $data
     */
    public function createReworkWorkOrder(User $actor, WarrantyClaim $claim, array $data = []): WorkOrder
    {
        if ((int) $actor->tenant_id !== (int) $claim->tenant_id || ! $actor->hasPermissionTo('work_orders.create') || ! $actor->canAccessBranch($claim->branch_id)) {
            throw new AuthorizationException('Anda tidak berwenang menerbitkan Work Order perbaikan klaim garansi pada cabang ini.');
        }

        return DB::transaction(function () use ($actor, $claim, $data): WorkOrder {
            $lockedClaim = WarrantyClaim::withoutGlobalScopes()->lockForUpdate()->findOrFail($claim->id);

            if ($lockedClaim->status !== 'approved') {
                throw ValidationException::withMessages([
                    'claim' => ['Work Order perbaikan ulang hanya dapat dibuat dari klaim garansi yang telah disetujui (approved).'],
                ]);
            }

            if ($lockedClaim->rework_work_order_id !== null) {
                throw ValidationException::withMessages([
                    'claim' => ['Klaim garansi ini sudah memiliki Work Order perbaikan ulang yang aktif.'],
                ]);
            }

            $originWo = WorkOrder::withoutGlobalScopes()->findOrFail($lockedClaim->origin_work_order_id);
            $branchId = ! empty($data['branch_id']) ? (int) $data['branch_id'] : $lockedClaim->branch_id;
            $branch = Branch::withoutTenantScope()->where('tenant_id', $lockedClaim->tenant_id)->findOrFail($branchId);

            $woPrefix = $branch->wo_prefix ?: 'WO';
            $woNumber = $this->sequenceService->nextNumber('WO', $branch->id, $woPrefix);

            $reworkWo = WorkOrder::withoutGlobalScopes()->create([
                'tenant_id' => $lockedClaim->tenant_id,
                'branch_id' => $branch->id,
                'wo_number' => $woNumber,
                'customer_id' => $lockedClaim->customer_id,
                'fleet_company_id' => $originWo->fleet_company_id,
                'vehicle_id' => $lockedClaim->vehicle_id,
                'created_by' => $actor->id,
                'service_advisor_id' => $actor->id,
                'odometer' => $lockedClaim->claimed_odometer ?? $originWo->odometer_out ?? $originWo->odometer,
                'complaint' => "[KLAIM GARANSI {$lockedClaim->claim_number}] {$lockedClaim->customer_complaint}",
                'advisor_notes' => "Rework klaim garansi atas WO asal {$originWo->wo_number}. Ditanggung garansi bengkel (Rp 0 beban pelanggan).",
                'status' => WorkOrderStatus::InProgress->value,
                'entered_at' => now(),
                'has_approved_estimate' => true,
                'qc_passed' => false,
                'invoice_settled_or_credit_approved' => true,
                'is_warranty_rework' => true,
                'origin_work_order_id' => $originWo->id,
                'warranty_claim_id' => $lockedClaim->id,
                'internal_rework_cost' => 0,
            ]);

            $reworkItemsInput = ! empty($data['rework_items']) && is_array($data['rework_items'])
                ? $data['rework_items']
                : [
                    [
                        'item_type' => 'service',
                        'item_name' => 'Perbaikan Ulang Garansi Servis ('.$originWo->wo_number.')',
                        'qty' => 1,
                        'internal_cost' => (float) ($data['internal_labor_cost'] ?? 0),
                    ],
                ];

            $internalCostTotal = 0.0;

            foreach ($reworkItemsInput as $rItem) {
                $type = (string) ($rItem['item_type'] ?? 'service');
                $qty = max(0.01, (float) ($rItem['qty'] ?? 1));
                $sourceId = ! empty($rItem['sparepart_id']) ? (int) $rItem['sparepart_id'] : null;
                $codeSnapshot = null;
                $name = trim((string) ($rItem['item_name'] ?? 'Item Rework Garansi'));
                $unitInternalCost = max(0.0, (float) ($rItem['internal_cost'] ?? 0));

                if ($type === 'sparepart' && $sourceId) {
                    $part = Sparepart::withoutGlobalScopes()->where('tenant_id', $reworkWo->tenant_id)->findOrFail($sourceId);
                    $codeSnapshot = $part->sku;
                    $name = $rItem['item_name'] ?? $part->name;
                    $branchInv = BranchInventory::withoutGlobalScopes()
                        ->where('branch_id', $reworkWo->branch_id)
                        ->where('sparepart_id', $part->id)
                        ->first();
                    $unitInternalCost = $branchInv && (float) $branchInv->average_cost > 0
                        ? (float) $branchInv->average_cost
                        : (float) $part->cost_price;
                }

                // ATURAN #4 & #5: unit_price = 0 untuk pelanggan (tanpa tagihan/pendapatan ganda!), unit_cost_snapshot menyimpan beban internal bengkel!
                $woItem = WorkOrderItem::withoutGlobalScopes()->create([
                    'tenant_id' => $reworkWo->tenant_id,
                    'branch_id' => $reworkWo->branch_id,
                    'work_order_id' => $reworkWo->id,
                    'item_type' => $type,
                    'source_item_id' => $sourceId,
                    'item_code_snapshot' => $codeSnapshot,
                    'item_name' => $name,
                    'description' => 'Item cakupan klaim garansi '.$lockedClaim->claim_number.' (beban internal bengkel)',
                    'qty' => $qty,
                    'unit_price' => 0,
                    'unit_cost_snapshot' => $unitInternalCost,
                    'discount_amount' => 0,
                    'tax_rate' => 0,
                    'tax_amount' => 0,
                    'subtotal' => 0,
                    'work_status' => 'pending',
                    'is_approved' => true,
                    'is_additional' => false,
                ]);

                $internalCostTotal = round($internalCostTotal + ($qty * $unitInternalCost), 2);
            }

            if ($reworkWo->items()->where('item_type', 'sparepart')->exists()) {
                $this->inventoryService->reserveApprovedWorkOrderParts($reworkWo, null);
            }

            $reworkWo->update(['internal_rework_cost' => $internalCostTotal]);
            $lockedClaim->update([
                'rework_work_order_id' => $reworkWo->id,
                'status' => 'rework_in_progress',
                'internal_rework_cost' => $internalCostTotal,
            ]);

            WorkOrderStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $reworkWo->tenant_id,
                'branch_id' => $reworkWo->branch_id,
                'work_order_id' => $reworkWo->id,
                'previous_status' => null,
                'new_status' => $reworkWo->status,
                'changed_by' => $actor->id,
                'changed_at' => now(),
                'notes' => "Work Order perbaikan klaim garansi {$lockedClaim->claim_number} dibuat, terhubung ke WO asal {$originWo->wo_number}.",
                'reference_type' => WarrantyClaim::class,
                'reference_id' => $lockedClaim->id,
            ]);

            $this->auditLogger->log(
                action: 'warranty.rework_wo_created',
                module: 'warranties',
                entity: $reworkWo,
                newValues: [
                    'rework_wo_number' => $reworkWo->wo_number,
                    'origin_wo_number' => $originWo->wo_number,
                    'claim_number' => $lockedClaim->claim_number,
                    'internal_rework_cost' => $internalCostTotal,
                ],
                branchId: $reworkWo->branch_id,
            );

            return $reworkWo->load(['items', 'originWorkOrder', 'warrantyClaim']);
        });
    }

    public function syncClaimResolutionFromWorkOrder(WorkOrder $reworkWo): void
    {
        if (! $reworkWo->is_warranty_rework || ! $reworkWo->warranty_claim_id) {
            return;
        }

        $items = WorkOrderItem::withoutGlobalScopes()
            ->where('work_order_id', $reworkWo->id)
            ->where('work_status', '!=', 'cancelled')
            ->where('unit_price', '<=', 0)
            ->get();

        $internalCost = round((float) $items->sum(fn (WorkOrderItem $it) => (float) $it->qty * (float) $it->unit_cost_snapshot), 2);
        $finalCost = max((float) $reworkWo->internal_rework_cost, $internalCost);

        $reworkWo->update(['internal_rework_cost' => $finalCost]);
        WarrantyClaim::withoutGlobalScopes()
            ->whereKey($reworkWo->warranty_claim_id)
            ->update([
                'status' => 'resolved',
                'internal_rework_cost' => $finalCost,
                'resolved_at' => now(),
            ]);
    }

    /**
     * Ringkasan biaya klaim garansi internal (terpisah dari pendapatan!).
     *
     * @return array<string, mixed>
     */
    public function buildWarrantySummary(User $actor, ?int $branchId = null): array
    {
        $wQ = ServiceWarranty::query();
        $cQ = WarrantyClaim::query();

        if ($branchId !== null) {
            $wQ->where('branch_id', $branchId);
            $cQ->where('branch_id', $branchId);
        } elseif (! $actor->isOwner()) {
            $allowed = $actor->branches()->pluck('branches.id')->all();
            $wQ->whereIn('branch_id', $allowed ?: [0]);
            $cQ->whereIn('branch_id', $allowed ?: [0]);
        }

        $claims = $cQ->get();

        return [
            'active_warranties_count' => (clone $wQ)->where('status', 'active')->whereDate('end_date', '>=', today())->count(),
            'total_claims_count' => $claims->count(),
            'approved_or_resolved_claims_count' => $claims->whereIn('status', ['approved', 'rework_in_progress', 'resolved'])->count(),
            'rejected_claims_count' => $claims->where('status', 'rejected')->count(),
            'total_internal_rework_cost' => round((float) $claims->sum('internal_rework_cost'), 2),
        ];
    }

    public function assertCanViewOrSubmitWarranty(User $actor, ServiceWarranty $warranty): void
    {
        if ((int) $actor->tenant_id !== (int) $warranty->tenant_id) {
            throw new AuthorizationException('Akses garansi lintas tenant ditolak.');
        }

        if ($actor->isCustomer()) {
            if ($actor->customer_id === null || (int) $actor->customer_id !== (int) $warranty->customer_id) {
                throw new AuthorizationException('Anda hanya dapat mengakses atau mengklaim garansi kendaraan milik Anda sendiri.');
            }

            return;
        }

        if ($actor->isFleetManager()) {
            $belongs = ((int) $actor->fleet_company_id === (int) $warranty->fleet_company_id && $warranty->fleet_company_id !== null)
                || FleetUser::withoutGlobalScopes()
                    ->where('fleet_company_id', $warranty->fleet_company_id ?? 0)
                    ->where('user_id', $actor->id)
                    ->where('is_active', true)
                    ->exists();
            if (! $belongs) {
                throw new AuthorizationException('Anda hanya dapat mengakses garansi untuk unit armada perusahaan Anda.');
            }

            return;
        }

        if (! $actor->hasPermissionTo('work_orders.view')) {
            throw new AuthorizationException('Anda tidak memiliki izin mengakses modul garansi servis.');
        }
    }
}
