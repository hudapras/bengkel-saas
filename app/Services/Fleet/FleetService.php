<?php

namespace App\Services\Fleet;

use App\Models\FleetApprovalTier;
use App\Models\FleetCompany;
use App\Models\FleetDivision;
use App\Models\FleetUser;
use App\Models\FleetVehiclePlacementHistory;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Services\Reporting\ReportExportService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FleetService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly ReportExportService $exportService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCompany(array $data): FleetCompany
    {
        $tenantId = (int) $this->tenantContext->tenantId();

        return DB::transaction(function () use ($tenantId, $data): FleetCompany {
            $code = ! empty($data['code'])
                ? strtoupper(trim((string) $data['code']))
                : 'FLT-'.str_pad((string) (FleetCompany::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1), 3, '0', STR_PAD_LEFT);

            if (FleetCompany::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
                throw ValidationException::withMessages([
                    'code' => ["Kode perusahaan armada '{$code}' sudah digunakan di bengkel ini."],
                ]);
            }

            $company = FleetCompany::query()->create([
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => trim((string) $data['name']),
                'npwp' => $data['npwp'] ?? null,
                'pic_name' => $data['pic_name'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'approval_limit_amount' => isset($data['approval_limit_amount']) && $data['approval_limit_amount'] !== '' ? (float) $data['approval_limit_amount'] : null,
                'credit_limit' => isset($data['credit_limit']) && $data['credit_limit'] !== '' ? (float) $data['credit_limit'] : null,
                'payment_term_days' => isset($data['payment_term_days']) && $data['payment_term_days'] !== '' ? (int) $data['payment_term_days'] : 30,
                'status' => $data['status'] ?? 'active',
            ]);

            $this->auditLogger->log(
                action: 'fleet_company.created',
                module: 'fleet',
                entity: $company,
                newValues: [
                    'code' => $company->code,
                    'name' => $company->name,
                    'approval_limit_amount' => $company->approval_limit_amount,
                    'credit_limit' => $company->credit_limit,
                ],
            );

            return $company;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCompany(FleetCompany $company, array $data): FleetCompany
    {
        return DB::transaction(function () use ($company, $data): FleetCompany {
            $old = $company->only(['name', 'approval_limit_amount', 'credit_limit', 'payment_term_days', 'status']);

            $company->update([
                'name' => isset($data['name']) ? trim((string) $data['name']) : $company->name,
                'npwp' => array_key_exists('npwp', $data) ? $data['npwp'] : $company->npwp,
                'pic_name' => array_key_exists('pic_name', $data) ? $data['pic_name'] : $company->pic_name,
                'email' => array_key_exists('email', $data) ? $data['email'] : $company->email,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $company->phone,
                'address' => array_key_exists('address', $data) ? $data['address'] : $company->address,
                'approval_limit_amount' => array_key_exists('approval_limit_amount', $data)
                    ? ($data['approval_limit_amount'] !== null && $data['approval_limit_amount'] !== '' ? (float) $data['approval_limit_amount'] : null)
                    : $company->approval_limit_amount,
                'credit_limit' => array_key_exists('credit_limit', $data)
                    ? ($data['credit_limit'] !== null && $data['credit_limit'] !== '' ? (float) $data['credit_limit'] : null)
                    : $company->credit_limit,
                'payment_term_days' => isset($data['payment_term_days']) && $data['payment_term_days'] !== ''
                    ? (int) $data['payment_term_days']
                    : $company->payment_term_days,
                'status' => $data['status'] ?? $company->status,
            ]);

            $this->auditLogger->log(
                action: 'fleet_company.updated',
                module: 'fleet',
                entity: $company,
                oldValues: $old,
                newValues: $company->only(['name', 'approval_limit_amount', 'credit_limit', 'payment_term_days', 'status']),
            );

            return $company->fresh();
        });
    }

    /**
     * Membuat atau memperbarui divisi/cabang internal perusahaan armada (Phase 4C).
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertDivision(FleetCompany $company, array $data): FleetDivision
    {
        return DB::transaction(function () use ($company, $data): FleetDivision {
            $code = ! empty($data['code'])
                ? strtoupper(trim((string) $data['code']))
                : 'DIV-'.str_pad((string) (FleetDivision::withoutGlobalScopes()->where('fleet_company_id', $company->id)->count() + 1), 2, '0', STR_PAD_LEFT);

            $division = FleetDivision::withoutGlobalScopes()->updateOrCreate(
                [
                    'fleet_company_id' => $company->id,
                    'code' => $code,
                ],
                [
                    'tenant_id' => $company->tenant_id,
                    'name' => trim((string) $data['name']),
                    'description' => $data['description'] ?? null,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                ]
            );

            $this->auditLogger->log(
                action: 'fleet_company.division_saved',
                module: 'fleet',
                entity: $division,
                newValues: [
                    'fleet_company_id' => $company->id,
                    'code' => $division->code,
                    'name' => $division->name,
                    'is_active' => $division->is_active,
                ],
            );

            return $division;
        });
    }

    /**
     * Mengonfigurasi level persetujuan bertingkat (Multi-Tier Approval) per perusahaan armada (Phase 4C).
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertApprovalTier(FleetCompany $company, array $data): FleetApprovalTier
    {
        return DB::transaction(function () use ($company, $data): FleetApprovalTier {
            $tierLevel = (int) $data['tier_level'];
            $minAmount = isset($data['min_amount']) && $data['min_amount'] !== '' ? (float) $data['min_amount'] : 0.0;
            $maxAmount = isset($data['max_amount']) && $data['max_amount'] !== '' && $data['max_amount'] !== null
                ? (float) $data['max_amount']
                : null;

            if ($maxAmount !== null && $maxAmount < $minAmount) {
                throw ValidationException::withMessages([
                    'max_amount' => ['Batas maksimum level persetujuan tidak boleh lebih kecil dari batas minimum.'],
                ]);
            }

            $approverUserId = isset($data['approver_user_id']) && $data['approver_user_id'] !== '' && $data['approver_user_id'] !== null
                ? (int) $data['approver_user_id']
                : null;

            if ($approverUserId !== null) {
                $approver = User::withoutGlobalScopes()->findOrFail($approverUserId);
                if ((int) $approver->tenant_id !== (int) $company->tenant_id) {
                    throw ValidationException::withMessages([
                        'approver_user_id' => ['Pejabat penyetuju harus berasal dari tenant bengkel yang sama.'],
                    ]);
                }
            }

            $tier = FleetApprovalTier::withoutGlobalScopes()->updateOrCreate(
                [
                    'fleet_company_id' => $company->id,
                    'tier_level' => $tierLevel,
                ],
                [
                    'tenant_id' => $company->tenant_id,
                    'tier_name' => trim((string) $data['tier_name']),
                    'min_amount' => $minAmount,
                    'max_amount' => $maxAmount,
                    'required_fleet_role' => (string) ($data['required_fleet_role'] ?? 'pic_approver'),
                    'approver_user_id' => $approverUserId,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                ]
            );

            $this->auditLogger->log(
                action: 'fleet_company.approval_tier_saved',
                module: 'fleet',
                entity: $tier,
                newValues: [
                    'fleet_company_id' => $company->id,
                    'tier_level' => $tier->tier_level,
                    'tier_name' => $tier->tier_name,
                    'min_amount' => $tier->min_amount,
                    'max_amount' => $tier->max_amount,
                    'approver_user_id' => $tier->approver_user_id,
                    'is_active' => $tier->is_active,
                ],
            );

            return $tier->load('approver');
        });
    }

    /**
     * Menugaskan atau memperbarui hak akses pengguna PIC Armada / Driver / Viewer pada perusahaan & divisi armada.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertFleetUser(FleetCompany $company, array $data): FleetUser
    {
        return DB::transaction(function () use ($company, $data): FleetUser {
            $user = User::withoutGlobalScopes()->findOrFail((int) $data['user_id']);
            if ((int) $user->tenant_id !== (int) $company->tenant_id) {
                throw ValidationException::withMessages([
                    'user_id' => ['Pengguna harus berasal dari bengkel (tenant) yang sama.'],
                ]);
            }

            $divisionId = null;
            if (! empty($data['fleet_division_id'])) {
                $division = FleetDivision::withoutGlobalScopes()
                    ->where('fleet_company_id', $company->id)
                    ->findOrFail((int) $data['fleet_division_id']);
                $divisionId = $division->id;
            }

            $role = (string) ($data['fleet_role'] ?? 'pic_approver');
            $canApprove = array_key_exists('can_approve_estimate', $data)
                ? (bool) $data['can_approve_estimate']
                : ($role === 'pic_approver');

            if ($role !== 'pic_approver') {
                $canApprove = false;
            }

            $fleetUser = FleetUser::withoutGlobalScopes()->updateOrCreate(
                [
                    'fleet_company_id' => $company->id,
                    'user_id' => $user->id,
                ],
                [
                    'tenant_id' => $company->tenant_id,
                    'fleet_division_id' => array_key_exists('fleet_division_id', $data) ? $divisionId : null,
                    'fleet_role' => $role,
                    'can_approve_estimate' => $canApprove,
                    'approval_limit' => isset($data['approval_limit']) && $data['approval_limit'] !== '' ? (float) $data['approval_limit'] : null,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                ]
            );

            if ($fleetUser->is_active) {
                $user->update(['fleet_company_id' => $company->id]);
            }

            $this->auditLogger->log(
                action: 'fleet_company.pic_assigned',
                module: 'fleet',
                entity: $fleetUser,
                newValues: [
                    'fleet_company_id' => $company->id,
                    'fleet_division_id' => $fleetUser->fleet_division_id,
                    'user_id' => $user->id,
                    'fleet_role' => $fleetUser->fleet_role,
                    'can_approve_estimate' => $fleetUser->can_approve_estimate,
                    'approval_limit' => $fleetUser->approval_limit,
                ],
            );

            return $fleetUser->load(['user', 'division']);
        });
    }

    public function assignVehicle(
        FleetCompany $company,
        Vehicle $vehicle,
        ?int $divisionId = null,
        ?string $notes = null,
    ): Vehicle {
        if ((int) $vehicle->tenant_id !== (int) $company->tenant_id) {
            throw ValidationException::withMessages([
                'vehicle_id' => ['Kendaraan harus berada pada bengkel (tenant) yang sama.'],
            ]);
        }

        return DB::transaction(function () use ($company, $vehicle, $divisionId, $notes): Vehicle {
            if ($divisionId !== null) {
                $division = FleetDivision::withoutGlobalScopes()
                    ->where('fleet_company_id', $company->id)
                    ->find($divisionId);
                if (! $division) {
                    throw ValidationException::withMessages([
                        'fleet_division_id' => ['Divisi tujuan tidak ditemukan pada perusahaan armada ini.'],
                    ]);
                }
            }

            $previousCompanyId = $vehicle->fleet_company_id !== null ? (int) $vehicle->fleet_company_id : null;
            $previousDivisionId = $previousCompanyId === (int) $company->id && $vehicle->fleet_division_id !== null
                ? (int) $vehicle->fleet_division_id
                : null;

            $vehicle->update([
                'fleet_company_id' => $company->id,
                'fleet_division_id' => $divisionId,
            ]);

            if ($vehicle->customer && $vehicle->customer->fleet_company_id === null) {
                $vehicle->customer->update([
                    'fleet_company_id' => $company->id,
                    'customer_type' => 'corporate',
                ]);
            }

            if ($previousCompanyId !== (int) $company->id || $previousDivisionId !== $divisionId) {
                FleetVehiclePlacementHistory::withoutGlobalScopes()->create([
                    'tenant_id' => $company->tenant_id,
                    'fleet_company_id' => $company->id,
                    'vehicle_id' => $vehicle->id,
                    'from_division_id' => $previousDivisionId,
                    'to_division_id' => $divisionId,
                    'changed_by' => $this->tenantContext->user()?->id,
                    'notes' => $notes ?: ($previousDivisionId === null ? 'Penempatan awal kendaraan pada armada/divisi' : 'Mutasi penempatan divisi kendaraan'),
                    'changed_at' => now(),
                ]);
            }

            $this->auditLogger->log(
                action: 'fleet_company.vehicle_linked',
                module: 'fleet',
                entity: $vehicle,
                newValues: [
                    'fleet_company_id' => $company->id,
                    'from_division_id' => $previousDivisionId,
                    'to_division_id' => $divisionId,
                    'plate_number' => $vehicle->plate_number,
                ],
            );

            return $vehicle->fresh(['fleetDivision', 'placementHistories.fromDivision', 'placementHistories.toDivision']);
        });
    }

    /**
     * Rekap tagihan per unit kendaraan maupun rekap gabungan armada.
     *
     * @return array<string, mixed>
     */
    public function buildConsolidatedSummary(FleetCompany $company, ?int $divisionId = null): array
    {
        $query = Invoice::withoutGlobalScopes()
            ->with(['vehicle.fleetDivision', 'workOrder', 'branch'])
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id)
            ->where('status', '!=', 'voided');

        if ($divisionId !== null) {
            $query->whereHas('vehicle', fn ($vq) => $vq->where('fleet_division_id', $divisionId));
        }

        $invoices = $query->latest('id')->get();

        $totalInvoiced = round((float) $invoices->sum('grand_total'), 2);
        $totalPaidAndDp = round((float) $invoices->sum('paid_amount') + (float) $invoices->sum('dp_allocated_amount'), 2);
        $outstandingReceivables = round((float) $invoices->sum('balance_due'), 2);
        $remainingCreditLimit = $company->credit_limit !== null
            ? round(max(0, (float) $company->credit_limit - $outstandingReceivables), 2)
            : null;

        $perVehicle = $invoices->groupBy('vehicle_id')->map(function ($vehInvoices) {
            $veh = $vehInvoices->first()?->vehicle;

            return [
                'vehicle_id' => $veh?->id,
                'plate_number' => $veh?->plate_number ?? '-',
                'vehicle_label' => trim(($veh?->brand ?? '').' '.($veh?->model ?? '')),
                'division_name' => $veh?->fleetDivision?->name ?? 'Tanpa Divisi',
                'invoices_count' => $vehInvoices->count(),
                'total_invoiced' => round((float) $vehInvoices->sum('grand_total'), 2),
                'balance_due' => round((float) $vehInvoices->sum('balance_due'), 2),
            ];
        })->values()->all();

        return [
            'invoices_count' => $invoices->count(),
            'total_invoiced' => $totalInvoiced,
            'total_settled' => $totalPaidAndDp,
            'outstanding_receivables' => $outstandingReceivables,
            'credit_limit' => $company->credit_limit !== null ? (float) $company->credit_limit : null,
            'remaining_credit_limit' => $remainingCreditLimit,
            'per_vehicle_breakdown' => $perVehicle,
            'recent_invoices' => $invoices->take(20),
        ];
    }

    /**
     * 6.3 Monthly Billing Statement (Rekap Tagihan Bulanan Armada).
     * ATURAN KETAT: Bersifat murni baca (read-only) — TIDAK membuat duplikasi invoice dan TIDAK mengubah invoice asli.
     *
     * @return array<string, mixed>
     */
    public function buildMonthlyBillingStatement(
        User $actor,
        FleetCompany $company,
        ?string $periodYm = null,
        ?int $divisionId = null,
    ): array {
        $effectiveDivisionId = $this->assertAuthorizedForFleetDivision($actor, $company, $divisionId);
        $resolvedPeriod = ($periodYm && preg_match('/^\d{4}-\d{2}$/', $periodYm))
            ? $periodYm
            : now()->format('Y-m');

        $start = Carbon::createFromFormat('Y-m-d', $resolvedPeriod.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $query = Invoice::withoutGlobalScopes()
            ->with(['vehicle.fleetDivision', 'workOrder', 'branch'])
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id)
            ->where('status', '!=', 'voided')
            ->where(function ($q) use ($start, $end): void {
                $q->whereBetween('issued_at', [$start, $end])
                    ->orWhere(function ($fb) use ($start, $end): void {
                        $fb->whereNull('issued_at')->whereBetween('created_at', [$start, $end]);
                    });
            });

        if ($effectiveDivisionId !== null) {
            $query->whereHas('vehicle', fn ($vq) => $vq->where('fleet_division_id', $effectiveDivisionId));
        }

        $invoices = $query->orderBy('issued_at')->orderBy('id')->get();
        $today = Carbon::today();

        $items = $invoices->map(function (Invoice $inv) use ($today): array {
            $isOverdue = (float) $inv->balance_due > 0
                && $inv->due_date !== null
                && Carbon::parse($inv->due_date)->startOfDay()->lt($today);

            return [
                'invoice_id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'work_order_id' => $inv->work_order_id,
                'wo_number' => $inv->workOrder?->wo_number ?? '-',
                'branch_name' => $inv->branch?->name ?? '-',
                'vehicle_id' => $inv->vehicle_id,
                'plate_number' => $inv->vehicle?->plate_number ?? '-',
                'vehicle_label' => trim(($inv->vehicle?->brand ?? '').' '.($inv->vehicle?->model ?? '')),
                'division_id' => $inv->vehicle?->fleet_division_id,
                'division_name' => $inv->vehicle?->fleetDivision?->name ?? 'Tanpa Divisi',
                'issued_at' => ($inv->issued_at ?? $inv->created_at)?->toDateString(),
                'due_date' => $inv->due_date ? Carbon::parse($inv->due_date)->toDateString() : null,
                'status' => $inv->status,
                'is_overdue' => $isOverdue,
                'subtotal_services' => round((float) $inv->subtotal_services, 2),
                'subtotal_parts' => round((float) $inv->subtotal_parts + (float) $inv->additional_fees, 2),
                'discount_amount' => round((float) $inv->discount_amount, 2),
                'tax_amount' => round((float) $inv->tax_amount, 2),
                'grand_total' => round((float) $inv->grand_total, 2),
                'paid_amount' => round((float) $inv->paid_amount, 2),
                'dp_allocated_amount' => round((float) $inv->dp_allocated_amount, 2),
                'balance_due' => round((float) $inv->balance_due, 2),
            ];
        })->values()->all();

        $overdueRows = array_filter($items, fn (array $r) => $r['is_overdue']);

        return [
            'statement_code' => 'STMT-'.$company->code.'-'.str_replace('-', '', $resolvedPeriod).($effectiveDivisionId ? "-DIV{$effectiveDivisionId}" : ''),
            'company' => [
                'id' => $company->id,
                'code' => $company->code,
                'name' => $company->name,
                'payment_term_days' => $company->payment_term_days,
            ],
            'period_ym' => $resolvedPeriod,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'fleet_division_id' => $effectiveDivisionId,
            'disclaimer' => 'Rekap tagihan bulanan (Monthly Billing Statement) bersifat agregasi baca atas invoice sah dan tidak menerbitkan tagihan ganda maupun mengubah dokumen invoice asli.',
            'summary' => [
                'invoices_count' => count($items),
                'work_orders_count' => $invoices->pluck('work_order_id')->filter()->unique()->count(),
                'vehicles_count' => $invoices->pluck('vehicle_id')->filter()->unique()->count(),
                'subtotal_services' => round((float) $invoices->sum('subtotal_services'), 2),
                'subtotal_parts' => round((float) $invoices->sum('subtotal_parts') + (float) $invoices->sum('additional_fees'), 2),
                'discount_amount' => round((float) $invoices->sum('discount_amount'), 2),
                'tax_amount' => round((float) $invoices->sum('tax_amount'), 2),
                'grand_total' => round((float) $invoices->sum('grand_total'), 2),
                'paid_amount' => round((float) $invoices->sum('paid_amount'), 2),
                'dp_allocated_amount' => round((float) $invoices->sum('dp_allocated_amount'), 2),
                'total_settled' => round((float) $invoices->sum('paid_amount') + (float) $invoices->sum('dp_allocated_amount'), 2),
                'balance_due' => round((float) $invoices->sum('balance_due'), 2),
                'overdue_invoices_count' => count($overdueRows),
                'overdue_balance_due' => round(array_sum(array_column($overdueRows, 'balance_due')), 2),
            ],
            'items' => $items,
        ];
    }

    public function exportMonthlyBillingStatement(
        User $actor,
        FleetCompany $company,
        ?string $periodYm = null,
        ?int $divisionId = null,
        string $format = 'xlsx',
    ): StreamedResponse {
        $stmt = $this->buildMonthlyBillingStatement($actor, $company, $periodYm, $divisionId);
        $tenant = Tenant::withoutGlobalScopes()->findOrFail($company->tenant_id);

        $meta = [
            'Nama Bengkel' => $tenant->business_name ?: $tenant->name,
            'Perusahaan Armada' => "{$company->code} - {$company->name}",
            'Kode Statement' => $stmt['statement_code'],
            'Periode Tagihan' => "{$stmt['period_start']} s/d {$stmt['period_end']}",
            'Total Tagihan / Sisa Piutang' => 'Rp '.number_format($stmt['summary']['grand_total'], 0, ',', '.').' / Sisa Rp '.number_format($stmt['summary']['balance_due'], 0, ',', '.'),
            'Tanggal Cetak' => now()->format('d/m/Y H:i:s'),
        ];

        $headers = ['No. Invoice', 'No. WO', 'Plat Nomor', 'Divisi', 'Tgl Terbit', 'Jatuh Tempo', 'Jasa (Rp)', 'Suku Cadang (Rp)', 'Diskon (Rp)', 'Pajak (Rp)', 'Total (Rp)', 'Terbayar/DP (Rp)', 'Sisa (Rp)', 'Status'];
        $rows = array_map(fn (array $r) => [
            $r['invoice_number'],
            $r['wo_number'],
            $r['plate_number'],
            $r['division_name'],
            $r['issued_at'] ?? '-',
            $r['due_date'] ?? '-',
            'Rp '.number_format($r['subtotal_services'], 0, ',', '.'),
            'Rp '.number_format($r['subtotal_parts'], 0, ',', '.'),
            'Rp '.number_format($r['discount_amount'], 0, ',', '.'),
            'Rp '.number_format($r['tax_amount'], 0, ',', '.'),
            'Rp '.number_format($r['grand_total'], 0, ',', '.'),
            'Rp '.number_format($r['paid_amount'] + $r['dp_allocated_amount'], 0, ',', '.'),
            'Rp '.number_format($r['balance_due'], 0, ',', '.'),
            $r['is_overdue'] ? 'JATUH TEMPO' : strtoupper($r['status']),
        ], $stmt['items']);

        $title = "Monthly Billing Statement Armada {$company->name} ({$stmt['period_ym']})";
        $baseName = 'monthly-statement-'.strtolower($company->code).'-'.$stmt['period_ym'];

        return $format === 'pdf'
            ? $this->exportService->downloadPdf('fleet', $baseName, $title, $meta, $headers, $rows)
            : $this->exportService->downloadExcelXlsx('fleet', $baseName, $title, $meta, $headers, $rows);
    }

    /**
     * 6.4 Laporan Biaya per Kendaraan Armada (Vehicle Cost Report).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildVehicleCostReport(User $actor, FleetCompany $company, array $filters = []): array
    {
        $requestedDiv = isset($filters['fleet_division_id']) && $filters['fleet_division_id'] !== ''
            ? (int) $filters['fleet_division_id']
            : null;
        $effectiveDivisionId = $this->assertAuthorizedForFleetDivision($actor, $company, $requestedDiv);

        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->startOfDay()
            : now()->subMonths(6)->startOfMonth();
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->endOfDay()
            : now()->endOfDay();

        $vehQuery = Vehicle::withoutGlobalScopes()
            ->with('fleetDivision')
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id);

        if ($effectiveDivisionId !== null) {
            $vehQuery->where('fleet_division_id', $effectiveDivisionId);
        }

        if (! empty($filters['vehicle_id'])) {
            $vehQuery->where('id', (int) $filters['vehicle_id']);
        }

        $vehicles = $vehQuery->orderBy('plate_number')->get();
        $vehicleIds = $vehicles->pluck('id')->all();

        $invQuery = Invoice::withoutGlobalScopes()
            ->with('workOrder')
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id)
            ->where('status', '!=', 'voided')
            ->whereIn('vehicle_id', $vehicleIds ?: [0])
            ->where(function ($q) use ($dateFrom, $dateTo): void {
                $q->whereBetween('issued_at', [$dateFrom, $dateTo])
                    ->orWhere(function ($fb) use ($dateFrom, $dateTo): void {
                        $fb->whereNull('issued_at')->whereBetween('created_at', [$dateFrom, $dateTo]);
                    });
            });

        if (! empty($filters['payment_status'])) {
            $invQuery->where('status', (string) $filters['payment_status']);
        }

        $invoicesByVehicle = $invQuery->get()->groupBy('vehicle_id');
        $wosByVehicle = WorkOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->tenant_id)
            ->where('fleet_company_id', $company->id)
            ->whereIn('vehicle_id', $vehicleIds ?: [0])
            ->whereBetween('created_at', [$dateFrom, $dateTo])
            ->orderByDesc('id')
            ->get()
            ->groupBy('vehicle_id');

        $rows = [];
        foreach ($vehicles as $veh) {
            $vehInvs = $invoicesByVehicle->get($veh->id, collect());
            $vehWos = $wosByVehicle->get($veh->id, collect());

            if (! empty($filters['payment_status']) && $vehInvs->isEmpty()) {
                continue;
            }

            $serviceCost = round((float) $vehInvs->sum('subtotal_services'), 2);
            $partCost = round((float) $vehInvs->sum('subtotal_parts') + (float) $vehInvs->sum('additional_fees'), 2);
            $totalCost = round((float) $vehInvs->sum('grand_total'), 2);
            $balanceDue = round((float) $vehInvs->sum('balance_due'), 2);

            $paymentStatusSummary = $vehInvs->isEmpty()
                ? 'no_invoice'
                : ($balanceDue <= 0 ? 'paid' : ((float) $vehInvs->sum('paid_amount') + (float) $vehInvs->sum('dp_allocated_amount') > 0 ? 'partial' : 'unpaid'));

            $invByWo = $vehInvs->keyBy('work_order_id');
            $woHistory = $vehWos->map(function (WorkOrder $wo) use ($invByWo): array {
                $inv = $invByWo->get($wo->id);

                return [
                    'work_order_id' => $wo->id,
                    'wo_number' => $wo->wo_number,
                    'wo_status' => $wo->status,
                    'opened_at' => $wo->created_at?->toDateString(),
                    'invoice_number' => $inv?->invoice_number,
                    'payment_status' => $inv?->status ?? 'unbilled',
                    'service_cost' => $inv ? round((float) $inv->subtotal_services, 2) : 0.0,
                    'sparepart_cost' => $inv ? round((float) $inv->subtotal_parts + (float) $inv->additional_fees, 2) : 0.0,
                    'grand_total' => $inv ? round((float) $inv->grand_total, 2) : 0.0,
                    'balance_due' => $inv ? round((float) $inv->balance_due, 2) : 0.0,
                ];
            })->values()->all();

            $rows[] = [
                'vehicle_id' => $veh->id,
                'plate_number' => $veh->plate_number,
                'vehicle_label' => trim("{$veh->brand} {$veh->model}"),
                'fleet_division_id' => $veh->fleet_division_id,
                'division_name' => $veh->fleetDivision?->name ?? 'Tanpa Divisi',
                'work_orders_count' => $vehWos->count(),
                'invoices_count' => $vehInvs->count(),
                'service_cost' => $serviceCost,
                'sparepart_cost' => $partCost,
                'discount_amount' => round((float) $vehInvs->sum('discount_amount'), 2),
                'tax_amount' => round((float) $vehInvs->sum('tax_amount'), 2),
                'total_service_cost' => $totalCost,
                'balance_due' => $balanceDue,
                'payment_status' => $paymentStatusSummary,
                'work_orders' => $woHistory,
            ];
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
            'fleet_division_id' => $effectiveDivisionId,
            'summary' => [
                'vehicles_count' => count($rows),
                'total_service_spend' => round(array_sum(array_column($rows, 'service_cost')), 2),
                'total_sparepart_spend' => round(array_sum(array_column($rows, 'sparepart_cost')), 2),
                'grand_total_spend' => round(array_sum(array_column($rows, 'total_service_cost')), 2),
                'outstanding_balance_due' => round(array_sum(array_column($rows, 'balance_due')), 2),
            ],
            'vehicles' => $rows,
        ];
    }

    public function assertAuthorizedForFleetDivision(User $actor, FleetCompany $company, ?int $requestedDivisionId = null): ?int
    {
        if ((int) $actor->tenant_id !== (int) $company->tenant_id) {
            throw new AuthorizationException('Akses lintas tenant ditolak.');
        }

        if ($actor->isFleetManager()) {
            $fleetUser = FleetUser::withoutGlobalScopes()
                ->where('fleet_company_id', $company->id)
                ->where('user_id', $actor->id)
                ->where('is_active', true)
                ->first();

            $matchesPrimary = (int) $actor->fleet_company_id === (int) $company->id;
            if (! $fleetUser && ! $matchesPrimary) {
                throw new AuthorizationException('Anda bukan pengguna berwenang pada perusahaan armada ini.');
            }

            if ($fleetUser && $fleetUser->fleet_division_id !== null) {
                if ($requestedDivisionId !== null && (int) $requestedDivisionId !== (int) $fleetUser->fleet_division_id) {
                    throw new AuthorizationException('Akun divisi armada Anda hanya berwenang melihat laporan divisi Anda sendiri.');
                }

                return (int) $fleetUser->fleet_division_id;
            }
        } elseif (! $actor->hasPermissionTo('fleet.view') && ! $actor->hasPermissionTo('reports.view')) {
            throw new AuthorizationException('Anda tidak memiliki izin mengakses laporan biaya armada.');
        }

        return $requestedDivisionId;
    }
}
