<?php

namespace App\Services\WorkOrder;

use App\Enums\BookingStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Customer;
use App\Models\MechanicAssignment;
use App\Models\Sparepart;
use App\Models\Vehicle;
use App\Models\VehicleCheckin;
use App\Models\VehicleService as CatalogServiceModel;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Models\WorkOrderStatusHistory;
use App\Services\AuditLogger;
use App\Services\DocumentSequenceService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkOrderService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentSequenceService $sequenceService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Membuat Work Order dari proses Check-in (atau konversi Booking) secara atomik.
     * Mencegah 1 Booking dikonversi menjadi lebih dari 1 Work Order!
     *
     * @param  array<string, mixed>  $data
     */
    public function createWorkOrder(array $data, ?VehicleCheckin $checkin = null, ?Booking $booking = null): WorkOrder
    {
        return DB::transaction(function () use ($data, $checkin, $booking): WorkOrder {
            $tenant = $this->tenantContext->tenant();
            $actor = $this->tenantContext->user();

            $lockedBooking = null;
            if ($booking || ! empty($data['booking_id'])) {
                $bookingId = $booking ? $booking->id : (int) $data['booking_id'];
                $lockedBooking = Booking::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->lockForUpdate()
                    ->findOrFail($bookingId);

                // ATURAN WAJIB #7: Satu booking TIDAK BOLEH dikonversi menjadi WO berkali-kali!
                if (WorkOrder::withoutGlobalScopes()->where('booking_id', $lockedBooking->id)->exists()) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking ini sudah pernah dikonversi menjadi Work Order dan tidak dapat dikonversi ulang.'],
                    ]);
                }

                if (in_array($lockedBooking->status, [BookingStatus::Cancelled->value, BookingStatus::Expired->value], true)) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking yang telah dibatalkan atau kedaluwarsa tidak dapat dikonversi menjadi Work Order.'],
                    ]);
                }

                if ($lockedBooking->dp_mode_snapshot === 'mandatory' && (float) $lockedBooking->dp_paid_amount < (float) $lockedBooking->dp_required_amount) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking dengan DP wajib belum memiliki pembayaran DP sah sehingga belum dapat dibuatkan Work Order.'],
                    ]);
                }

                if (! $checkin && ! in_array($lockedBooking->status, [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value], true)) {
                    throw ValidationException::withMessages([
                        'booking_id' => ['Booking harus berstatus Terkonfirmasi atau Check-in sebelum dikonversi menjadi Work Order.'],
                    ]);
                }
            }

            $branchId = (int) ($checkin?->branch_id ?? $lockedBooking?->branch_id ?? $data['branch_id'] ?? $this->tenantContext->branchId());
            $branch = Branch::withoutTenantScope()
                ->where('tenant_id', $tenant->id)
                ->findOrFail($branchId);

            if ($actor && ! $actor->isOwner() && ! $actor->canAccessBranch($branch)) {
                abort(403, 'Anda tidak memiliki akses pada cabang tersebut.');
            }

            $customerId = (int) ($checkin?->customer_id ?? $lockedBooking?->customer_id ?? $data['customer_id']);
            $vehicleId = (int) ($checkin?->vehicle_id ?? $lockedBooking?->vehicle_id ?? $data['vehicle_id']);

            $customer = Customer::query()->findOrFail($customerId);
            $vehicle = Vehicle::query()->findOrFail($vehicleId);

            if ((int) $vehicle->customer_id !== (int) $customer->id) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['Kendaraan tidak terdaftar atas nama pelanggan tersebut.'],
                ]);
            }

            $initialStatus = $checkin
                ? WorkOrderStatus::CheckedIn->value
                : ($data['status'] ?? WorkOrderStatus::CheckedIn->value);

            $woPrefix = $branch->wo_prefix ?: 'WO';
            $woNumber = $this->sequenceService->nextNumber('WO', $branch->id, $woPrefix);

            $workOrder = WorkOrder::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'wo_number' => $woNumber,
                'booking_id' => $lockedBooking?->id,
                'vehicle_checkin_id' => $checkin?->id,
                'customer_id' => $customer->id,
                'fleet_company_id' => $vehicle->fleet_company_id ?? $customer->fleet_company_id,
                'vehicle_id' => $vehicle->id,
                'created_by' => $actor->id,
                'service_advisor_id' => $data['service_advisor_id'] ?? $actor->id,
                'odometer' => (int) ($checkin?->odometer_value ?? $data['odometer'] ?? $vehicle->current_odometer),
                'complaint' => trim((string) ($checkin?->customer_complaint ?? $lockedBooking?->complaint ?? $data['complaint'])),
                'advisor_notes' => $checkin?->advisor_notes ?? $data['advisor_notes'] ?? null,
                'status' => $initialStatus,
                'entered_at' => $checkin?->checked_in_at ?? now(),
                'target_completion_at' => ! empty($data['target_completion_at']) ? now()->parse($data['target_completion_at']) : null,
            ]);

            // Salin layanan dari booking sebagai snapshot item awal WO (belum berstatus disetujui estimasi)
            if ($lockedBooking) {
                if ($lockedBooking->status === BookingStatus::Confirmed->value) {
                    $lockedBooking->update([
                        'status' => BookingStatus::CheckedIn->value,
                        'checked_in_at' => $lockedBooking->checked_in_at ?? now(),
                    ]);
                }

                $lockedBooking->loadMissing('services');
                foreach ($lockedBooking->services as $bSvc) {
                    $this->addItem($workOrder, [
                        'item_type' => 'service',
                        'source_item_id' => $bSvc->vehicle_service_id,
                        'item_code_snapshot' => $bSvc->service_code_snapshot,
                        'item_name' => $bSvc->service_name,
                        'qty' => (float) $bSvc->qty,
                        'unit_price' => (float) $bSvc->unit_price_snapshot,
                        'discount_amount' => 0,
                        'tax_rate' => (float) $tenant->tax_percentage,
                    ]);
                }
            }

            WorkOrderStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'work_order_id' => $workOrder->id,
                'previous_status' => null,
                'new_status' => $initialStatus,
                'changed_by' => $actor->id,
                'changed_at' => now(),
                'notes' => $lockedBooking
                    ? "Work Order dibuat dari Booking {$lockedBooking->booking_number}."
                    : 'Work Order baru dibuat.',
                'reference_type' => $lockedBooking ? Booking::class : ($checkin ? VehicleCheckin::class : null),
                'reference_id' => $lockedBooking?->id ?? $checkin?->id,
            ]);

            $this->auditLogger->log(
                action: 'work_order.created',
                module: 'work_orders',
                entity: $workOrder,
                newValues: [
                    'wo_number' => $workOrder->wo_number,
                    'status' => $workOrder->status,
                    'booking_id' => $workOrder->booking_id,
                ],
                branchId: $branch->id,
            );

            return $workOrder->load(['customer', 'vehicle', 'items', 'statusHistories']);
        });
    }

    /**
     * Menambahkan item jasa / suku cadang ke WO dengan penyimpanan harga sebagai SNAPSHOT transaksi.
     * Perubahan harga master di kemudian hari tidak pernah mengubah harga item WO yang telah dibuat.
     *
     * @param  array<string, mixed>  $itemData
     */
    public function addItem(WorkOrder $workOrder, array $itemData): WorkOrderItem
    {
        if (in_array($workOrder->status, [WorkOrderStatus::Completed->value, WorkOrderStatus::Cancelled->value], true)) {
            throw ValidationException::withMessages([
                'work_order' => ['Tidak dapat menambah pekerjaan pada Work Order yang sudah selesai atau dibatalkan.'],
            ]);
        }

        $tenant = $this->tenantContext->tenant();
        $itemType = $itemData['item_type'] ?? 'service';
        $sourceId = ! empty($itemData['source_item_id']) ? (int) $itemData['source_item_id'] : null;

        $codeSnapshot = $itemData['item_code_snapshot'] ?? null;
        $itemName = $itemData['item_name'] ?? '';
        $unitPrice = isset($itemData['unit_price']) ? (float) $itemData['unit_price'] : 0.0;
        $unitCostSnapshot = isset($itemData['unit_cost_snapshot']) ? (float) $itemData['unit_cost_snapshot'] : 0.0;

        if ($sourceId === null && ! empty($itemData['sparepart_id'])) {
            $sourceId = (int) $itemData['sparepart_id'];
            $itemType = 'sparepart';
        }

        if ($itemType === 'service' && $sourceId && ($itemName === '' || ! array_key_exists('unit_price', $itemData))) {
            $catalogSvc = CatalogServiceModel::query()->find($sourceId);
            if ($catalogSvc) {
                $codeSnapshot = $codeSnapshot ?: $catalogSvc->code;
                $itemName = $itemName !== '' ? $itemName : $catalogSvc->name;
                if (! array_key_exists('unit_price', $itemData)) {
                    $unitPrice = (float) $catalogSvc->base_price;
                }
            }
        } elseif ($itemType === 'sparepart' && $sourceId) {
            $catalogPart = Sparepart::withoutGlobalScopes()
                ->where('tenant_id', $workOrder->tenant_id)
                ->find($sourceId);
            if ($catalogPart) {
                $codeSnapshot = $codeSnapshot ?: $catalogPart->sku;
                $itemName = $itemName !== '' ? $itemName : $catalogPart->name;
                if (! array_key_exists('unit_price', $itemData)) {
                    $unitPrice = (float) $catalogPart->selling_price;
                }
                if (! array_key_exists('unit_cost_snapshot', $itemData)) {
                    $branchInv = BranchInventory::withoutGlobalScopes()
                        ->where('branch_id', $workOrder->branch_id)
                        ->where('sparepart_id', $catalogPart->id)
                        ->first();
                    $unitCostSnapshot = $branchInv && (float) $branchInv->average_cost > 0
                        ? (float) $branchInv->average_cost
                        : (float) $catalogPart->cost_price;
                }
            }
        }

        $qty = max(0.01, (float) ($itemData['qty'] ?? 1));
        $grossLine = round($qty * $unitPrice, 2);
        $discount = max(0, (float) ($itemData['discount_amount'] ?? 0));

        if ($discount > $grossLine) {
            throw ValidationException::withMessages([
                'discount_amount' => ['Nominal diskon item tidak boleh melebihi harga kotor item pekerjaan.'],
            ]);
        }

        $taxRate = isset($itemData['tax_rate']) ? (float) $itemData['tax_rate'] : (float) ($tenant?->tax_percentage ?? 11.0);

        $netBeforeTax = round($grossLine - $discount, 2);
        $taxAmount = round($netBeforeTax * ($taxRate / 100), 2);
        $subtotal = round($netBeforeTax + $taxAmount, 2);

        $isAdditional = (bool) $workOrder->has_approved_estimate;

        $defaultMechanicId = $itemData['mechanic_id'] ?? null;
        if ($defaultMechanicId === null) {
            $defaultMechanicId = MechanicAssignment::withoutGlobalScopes()
                ->where('work_order_id', $workOrder->id)
                ->whereNull('work_order_item_id')
                ->where('assignment_role', 'lead')
                ->where('status', '!=', 'cancelled')
                ->value('mechanic_id');
        }

        $item = WorkOrderItem::query()->create([
            'tenant_id' => $workOrder->tenant_id,
            'branch_id' => $workOrder->branch_id,
            'work_order_id' => $workOrder->id,
            'item_type' => $itemType,
            'source_item_id' => $sourceId,
            'item_code_snapshot' => $codeSnapshot,
            'item_name' => $itemName,
            'description' => $itemData['description'] ?? null,
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'unit_cost_snapshot' => $unitCostSnapshot,
            'discount_amount' => $discount,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'subtotal' => $subtotal,
            'mechanic_id' => $defaultMechanicId,
            'work_status' => $defaultMechanicId ? 'assigned' : 'pending',
            'is_approved' => false,
            'is_additional' => $isAdditional,
        ]);

        // ATURAN PHASE 4D #4: Penambahan item berbayar pada WO klaim garansi WAJIB melalui persetujuan estimasi baru pelanggan!
        if ($workOrder->is_warranty_rework && $subtotal > 0) {
            $workOrder->update([
                'has_approved_estimate' => false,
                'invoice_settled_or_credit_approved' => false,
            ]);
        }

        $this->auditLogger->log(
            action: 'work_order.item_added',
            module: 'work_orders',
            entity: $item,
            newValues: [
                'wo_number' => $workOrder->wo_number,
                'item_name' => $item->item_name,
                'unit_price' => $item->unit_price,
                'subtotal' => $item->subtotal,
            ],
            branchId: $workOrder->branch_id,
        );

        return $item;
    }
}
