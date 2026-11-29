<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\EstimateResource;
use App\Models\Estimate;
use App\Models\EstimateVersion;
use App\Models\MechanicWorkLog;
use App\Models\WorkOrder;
use App\Services\Estimate\EstimateApprovalService;
use App\Services\Estimate\EstimateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EstimateApiController extends ApiController
{
    public function __construct(
        private readonly EstimateService $estimateService,
        private readonly EstimateApprovalService $approvalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Estimate::class);
        $user = $request->user();

        $query = Estimate::query()->with(['versions.items', 'versions.tierApprovals', 'approvals']);

        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where(function ($fq) use ($user): void {
                $fq->where('fleet_company_id', $user->fleet_company_id ?? 0)
                    ->orWhereIn('fleet_company_id', \App\Models\FleetUser::withoutGlobalScopes()
                        ->where('user_id', $user->id)
                        ->where('is_active', true)
                        ->pluck('fleet_company_id'));
            });
        }

        if ($fleetDivisionId = $request->query('fleet_division_id')) {
            $query->whereHas('vehicle', fn ($vq) => $vq->where('fleet_division_id', (int) $fleetDivisionId));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(EstimateResource::collection($paginator), $paginator, 'Daftar estimasi berhasil dimuat.');
    }

    public function show(Estimate $estimate): JsonResponse
    {
        $this->authorize('view', $estimate);

        return $this->success(
            new EstimateResource($estimate->load(['versions.items', 'approvals'])),
            'Detail estimasi berhasil dimuat.'
        );
    }

    public function showByWorkOrder(WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('view', $workOrder);

        $estimate = Estimate::query()
            ->where('work_order_id', $workOrder->id)
            ->with(['versions.items', 'approvals'])
            ->firstOrFail();

        $this->authorize('view', $estimate);

        return $this->success(new EstimateResource($estimate), 'Estimasi Work Order berhasil dimuat.');
    }

    public function store(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->authorize('createForWorkOrder', [Estimate::class, $workOrder]);

        $validated = $request->validate([
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'valid_until' => ['nullable', 'date'],
            'send_now' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*.work_order_item_id' => ['nullable', 'integer'],
            'items.*.item_type' => ['required_without:items.*.work_order_item_id', Rule::in(['service', 'sparepart', 'additional_fee'])],
            'items.*.source_item_id' => ['nullable', 'integer'],
            'items.*.sparepart_id' => ['nullable', 'integer'],
            'items.*.item_name' => ['required_without_all:items.*.work_order_item_id,items.*.source_item_id,items.*.sparepart_id', 'nullable', 'string', 'max:180'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'additional_items' => ['nullable', 'array'],
            'additional_items.*.item_type' => ['required', Rule::in(['service', 'sparepart', 'additional_fee'])],
            'additional_items.*.source_item_id' => ['nullable', 'integer'],
            'additional_items.*.sparepart_id' => ['nullable', 'integer'],
            'additional_items.*.item_name' => ['required_without_all:additional_items.*.source_item_id,additional_items.*.sparepart_id', 'nullable', 'string', 'max:180'],
            'additional_items.*.description' => ['nullable', 'string', 'max:1000'],
            'additional_items.*.qty' => ['nullable', 'numeric', 'min:0.01'],
            'additional_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'additional_items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'additional_items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $version = $this->estimateService->createOrRevise($workOrder, $validated);
        $estimate = Estimate::withoutGlobalScopes()->with(['versions.items', 'approvals'])->findOrFail($version->estimate_id);

        return $this->success(
            new EstimateResource($estimate),
            "Estimasi {$estimate->estimate_number} ({$version->version_code}) berhasil dibuat.",
            201
        );
    }

    public function send(EstimateVersion $version): JsonResponse
    {
        $estimate = Estimate::query()->findOrFail($version->estimate_id);
        $this->authorize('send', $estimate);

        $updatedVersion = $this->estimateService->sendVersion($version);

        return $this->success(
            new EstimateResource($estimate->fresh(['versions.items', 'approvals'])),
            "Estimasi {$estimate->estimate_number} ({$updatedVersion->version_code}) berhasil dikirim ke pelanggan."
        );
    }

    public function generateOtpLink(Request $request, EstimateVersion $version): JsonResponse
    {
        $estimate = Estimate::query()->findOrFail($version->estimate_id);
        $this->authorize('send', $estimate);

        $validated = $request->validate([
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_contact' => ['nullable', 'string', 'max:120'],
            'expires_in_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
        ]);

        $generated = $this->approvalService->generateOtpApprovalLink($version, $validated);

        return $this->success([
            'token_uuid' => $generated['token_model']->uuid,
            'approval_url' => $generated['approval_url'],
            'token' => $generated['plain_token'],
            'otp_code' => $generated['plain_otp'],
            'recipient_name' => $generated['token_model']->recipient_name,
            'recipient_type' => $generated['token_model']->recipient_type,
            'expires_at' => $generated['token_model']->expires_at?->toIso8601String(),
        ], 'Tautan persetujuan sementara berpengaman OTP berhasil diterbitkan.', 201);
    }

    public function decidePortal(Request $request, EstimateVersion $version): JsonResponse
    {
        $estimate = Estimate::withoutGlobalScopes()->findOrFail($version->estimate_id);
        $this->authorize('decidePortal', $estimate);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $approval = $this->approvalService->decideViaPortal(
            actor: $request->user(),
            version: $version,
            decision: $validated['decision'],
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->success([
            'approval_id' => $approval->id,
            'decision' => $approval->decision,
            'channel' => $approval->channel,
            'estimate' => new EstimateResource($estimate->fresh(['versions.items', 'versions.tierApprovals', 'approvals'])),
        ], $approval->decision === 'approved' ? 'Estimasi berhasil disetujui.' : 'Estimasi telah ditolak.');
    }

    public function recordManualDecision(Request $request, EstimateVersion $version): JsonResponse
    {
        $estimate = Estimate::query()->findOrFail($version->estimate_id);
        $this->authorize('recordManualDecision', $estimate);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'confirmation_media' => ['required', Rule::in(['phone_call', 'in_person', 'whatsapp_reply'])],
            'approver_name' => ['required', 'string', 'max:150'],
            'approver_contact' => ['nullable', 'string', 'max:120'],
            'notes' => ['required', 'string', 'max:2000'],
        ]);

        $approval = $this->approvalService->recordManualAdvisorDecision(
            actor: $request->user(),
            version: $version,
            data: $validated,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->success([
            'approval_id' => $approval->id,
            'decision' => $approval->decision,
            'channel' => $approval->channel,
            'estimate' => new EstimateResource($estimate->fresh(['versions.items', 'approvals'])),
        ], 'Konfirmasi persetujuan manual berhasil dicatat.');
    }

    public function convertFinding(Request $request, MechanicWorkLog $workLog): JsonResponse
    {
        $workOrder = WorkOrder::query()->findOrFail($workLog->work_order_id);
        $this->authorize('createForWorkOrder', [Estimate::class, $workOrder]);

        $validated = $request->validate([
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'send_now' => ['nullable', 'boolean'],
            'additional_items' => ['nullable', 'array'],
            'additional_items.*.item_type' => ['required', Rule::in(['service', 'sparepart', 'additional_fee'])],
            'additional_items.*.source_item_id' => ['nullable', 'integer'],
            'additional_items.*.sparepart_id' => ['nullable', 'integer'],
            'additional_items.*.item_name' => ['required_without_all:additional_items.*.source_item_id,additional_items.*.sparepart_id', 'nullable', 'string', 'max:180'],
            'additional_items.*.qty' => ['nullable', 'numeric', 'min:0.01'],
            'additional_items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $version = $this->estimateService->convertMechanicFindingToRevision($workLog, $validated);
        $estimate = Estimate::withoutGlobalScopes()->with(['versions.items', 'approvals'])->findOrFail($version->estimate_id);

        return $this->success(
            new EstimateResource($estimate),
            "Temuan mekanik berhasil dikonversi menjadi revisi estimasi {$version->version_code}.",
            201
        );
    }
}
