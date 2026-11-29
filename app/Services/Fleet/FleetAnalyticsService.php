<?php

namespace App\Services\Fleet;

use App\Enums\WorkOrderStatus;
use App\Models\Branch;
use App\Models\FleetCompany;
use App\Models\Invoice;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\Platform\FeatureFlagService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;

class FleetAnalyticsService
{
    public const FEATURE_FLAG = 'v2_fleet_analytics';

    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly FleetService $fleetService,
    ) {}

    /**
     * V2-13: Analisis Armada Lanjutan (Jadwal perawatan, biaya, frekuensi servis, riwayat WO, & waktu henti dengan validasi kualitas data).
     * ATURAN KETAT:
     * - Identitas kendaraan menggunakan vehicles.id & vehicles.uuid yang stabil (BUKAN plate_number sebagai PK).
     * - Downtime TIDAK PERNAH dihitung/dikarang bila entered_at atau completed_at tidak tersedia/tidak valid; data tak lengkap ditandai eksplisit.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildAdvancedAnalytics(User $actor, FleetCompany $company, array $filters = []): array
    {
        if (! $this->featureFlagService->isEnabled(self::FEATURE_FLAG, $actor->tenant_id)) {
            throw new AuthorizationException('Fitur Analisis Armada Lanjutan (V2-13) belum diaktifkan untuk tenant ini.');
        }

        $requestedDiv = isset($filters['fleet_division_id']) && $filters['fleet_division_id'] !== ''
            ? (int) $filters['fleet_division_id']
            : null;
        $effectiveDivisionId = $this->fleetService->assertAuthorizedForFleetDivision($actor, $company, $requestedDiv);

        $branchId = isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null;
        if ($branchId !== null && ! $actor->isFleetManager()) {
            $branch = Branch::withoutGlobalScopes()->find($branchId);
            if (! $branch || (int) $branch->tenant_id !== (int) $actor->tenant_id || ! $actor->canAccessBranch($branch)) {
                throw new AuthorizationException('Anda tidak memiliki izin melihat analisis armada untuk cabang yang dipilih.');
            }
        }

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->startOfDay()
            : now()->subMonths(6)->startOfMonth();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->endOfDay()
            : now()->endOfDay();

        $vehQ = Vehicle::withoutGlobalScopes()
            ->with('fleetDivision')
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id);
        if ($effectiveDivisionId !== null) {
            $vehQ->where('fleet_division_id', $effectiveDivisionId);
        }
        $vehicles = $vehQ->orderBy('id')->get();
        $vehicleIds = $vehicles->pluck('id')->all();

        $woQ = WorkOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id)
            ->whereIn('vehicle_id', $vehicleIds ?: [0])
            ->where('status', '!=', WorkOrderStatus::Cancelled->value)
            ->whereBetween('created_at', [$dateFrom, $dateTo]);
        if ($branchId !== null) {
            $woQ->where('branch_id', $branchId);
        }
        $wosByVehicle = $woQ->orderByDesc('id')->get()->groupBy('vehicle_id');

        $invQ = Invoice::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id)
            ->whereIn('vehicle_id', $vehicleIds ?: [0])
            ->where('status', '!=', 'voided')
            ->whereBetween('issued_at', [$dateFrom, $dateTo]);
        if ($branchId !== null) {
            $invQ->where('branch_id', $branchId);
        }
        $invsByVehicle = $invQ->get()->groupBy('vehicle_id');

        $remindersByVehicle = ServiceReminder::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->whereIn('vehicle_id', $vehicleIds ?: [0])
            ->whereIn('status', ['scheduled', 'due'])
            ->orderBy('scheduled_date')
            ->get()
            ->groupBy('vehicle_id');

        $vehicleSummaries = [];
        $groupByDivision = [];
        $totalIncompleteDowntimeWos = 0;

        foreach ($vehicles as $veh) {
            $vWos = $wosByVehicle->get($veh->id, collect());
            $vInvs = $invsByVehicle->get($veh->id, collect());
            $vReminders = $remindersByVehicle->get($veh->id, collect());

            $validDowntimeHours = [];
            $incompleteDowntimeCount = 0;
            $dataFlags = [];

            foreach ($vWos as $wo) {
                if ($wo->status === WorkOrderStatus::Completed->value) {
                    if ($wo->entered_at !== null && $wo->completed_at !== null && $wo->completed_at->gte($wo->entered_at)) {
                        $validDowntimeHours[] = round($wo->entered_at->diffInMinutes($wo->completed_at) / 60, 2);
                    } else {
                        $incompleteDowntimeCount++;
                        $totalIncompleteDowntimeWos++;
                    }
                } else {
                    $incompleteDowntimeCount++;
                    $totalIncompleteDowntimeWos++;
                }
            }

            if ($incompleteDowntimeCount > 0) {
                $dataFlags[] = 'downtime_incomplete_for_some_work_orders';
            }
            if ((int) $veh->current_odometer <= 0) {
                $dataFlags[] = 'odometer_unavailable';
            }

            $totalDowntime = $validDowntimeHours !== [] ? round(array_sum($validDowntimeHours), 2) : null;
            $avgDowntime = $validDowntimeHours !== [] ? round(array_sum($validDowntimeHours) / count($validDowntimeHours), 2) : null;

            $divKey = $veh->fleet_division_id ? (string) $veh->fleet_division_id : 'unassigned';
            $divName = $veh->fleetDivision?->name ?? 'Tanpa Divisi';

            $totalCost = round((float) $vInvs->sum('grand_total'), 2);
            $vehicleSummaries[] = [
                'vehicle_id' => $veh->id,
                'vehicle_uuid' => $veh->uuid,
                'plate_number' => $veh->plate_number,
                'vehicle_label' => trim("{$veh->brand} {$veh->model}"),
                'fleet_division_id' => $veh->fleet_division_id,
                'division_name' => $divName,
                'service_frequency_count' => $vWos->count(),
                'total_service_cost' => $totalCost,
                'balance_due' => round((float) $vInvs->sum('balance_due'), 2),
                'downtime_measured_wo_count' => count($validDowntimeHours),
                'incomplete_downtime_wo_count' => $incompleteDowntimeCount,
                'total_downtime_hours' => $totalDowntime,
                'avg_downtime_hours' => $avgDowntime,
                'data_incomplete' => $dataFlags !== [],
                'data_quality_flags' => $dataFlags,
                'upcoming_schedules' => $vReminders->map(fn (ServiceReminder $r) => [
                    'reminder_id' => $r->id,
                    'scheduled_date' => $r->scheduled_date?->toDateString(),
                    'target_odometer' => $r->target_odometer,
                    'status' => $r->status,
                ])->values()->all(),
                'work_order_history' => $vWos->map(fn (WorkOrder $w) => [
                    'work_order_id' => $w->id,
                    'wo_number' => $w->wo_number,
                    'status' => $w->status,
                    'entered_at' => $w->entered_at?->toIso8601String(),
                    'completed_at' => $w->completed_at?->toIso8601String(),
                ])->values()->all(),
            ];

            if (! isset($groupByDivision[$divKey])) {
                $groupByDivision[$divKey] = [
                    'fleet_division_id' => $veh->fleet_division_id,
                    'division_name' => $divName,
                    'vehicles_count' => 0,
                    'total_work_orders' => 0,
                    'total_service_cost' => 0.0,
                ];
            }
            $groupByDivision[$divKey]['vehicles_count']++;
            $groupByDivision[$divKey]['total_work_orders'] += $vWos->count();
            $groupByDivision[$divKey]['total_service_cost'] = round($groupByDivision[$divKey]['total_service_cost'] + $totalCost, 2);
        }

        return [
            'company' => [
                'id' => $company->id,
                'code' => $company->code,
                'name' => $company->name,
            ],
            'period' => [
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
            ],
            'filters' => [
                'fleet_division_id' => $effectiveDivisionId,
                'branch_id' => $branchId,
            ],
            'metric_definitions' => [
                'vehicle_identity' => 'Menggunakan vehicles.id dan vehicles.uuid sebagai kunci primer stabil, bukan nomor polisi.',
                'service_frequency_count' => 'Jumlah work_orders berstatus bukan cancelled dalam rentang periode.',
                'total_service_cost' => 'Total grand_total dari invoices sah (status != voided) dalam periode.',
                'downtime_hours' => 'Hanya dihitung dari WO selesai dengan entered_at dan completed_at sah (completed_at >= entered_at); nilai null apabila data waktu tidak lengkap.',
            ],
            'data_quality_summary' => [
                'vehicles_evaluated' => count($vehicleSummaries),
                'incomplete_downtime_wo_count' => $totalIncompleteDowntimeWos,
            ],
            'fleet_group_summary' => array_values($groupByDivision),
            'vehicles' => $vehicleSummaries,
        ];
    }
}
