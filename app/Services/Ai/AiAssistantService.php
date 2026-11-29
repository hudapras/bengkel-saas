<?php

namespace App\Services\Ai;

use App\Contracts\AiAssistantProviderInterface;
use App\Enums\WorkOrderStatus;
use App\Integrations\Ai\SandboxRuleBasedAiProvider;
use App\Models\AiAssistantSuggestion;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AuditLogger;
use App\Services\Platform\FeatureFlagService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class AiAssistantService
{
    public const FEATURE_FLAG = 'v2_ai_assistant';

    public const ADVISORY_LABEL = 'SARAN AI — WAJIB DIEVALUASI MEKANIK (TIDAK MENGUBAH DATA OTOMATIS)';

    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * V2-14: Menghasilkan saran AI baca-saja untuk Work Order dengan minimisasi PII ketat.
     * ATURAN KESELAMATAN: Tidak pernah mengubah WO, estimasi, invoice, stok, maupun status pekerjaan!
     */
    public function generateForWorkOrder(User $actor, WorkOrder $workOrder): AiAssistantSuggestion
    {
        if (! $this->featureFlagService->isEnabled(self::FEATURE_FLAG, $actor->tenant_id)) {
            throw new AuthorizationException('Fitur Bantuan AI (V2-14) belum diaktifkan untuk tenant ini.');
        }

        if ((int) $actor->tenant_id !== (int) $workOrder->tenant_id || ! $actor->canAccessBranch($workOrder->branch_id)) {
            throw new AuthorizationException('Anda tidak memiliki izin menggunakan Bantuan AI pada cabang Work Order ini.');
        }

        $workOrder->loadMissing(['vehicle.vehicleType']);

        // Ambil maks 5 riwayat WO terdahulu pada kendaraan yang sama (vehicles.id) — HANYA data teknis!
        $priorWos = WorkOrder::withoutGlobalScopes()
            ->with('items:id,work_order_id,item_name,item_type')
            ->where('tenant_id', $workOrder->tenant_id)
            ->where('vehicle_id', $workOrder->vehicle_id)
            ->where('id', '!=', $workOrder->id)
            ->where('status', '!=', WorkOrderStatus::Cancelled->value)
            ->latest('id')
            ->limit(5)
            ->get();

        // Minimisasi PII: Hapus pola nomor telepon & email dari keluhan; JANGAN kirim nama/telepon/email/alamat/harga pelanggan!
        $sanitizedContext = [
            'vehicle' => [
                'vehicle_id' => $workOrder->vehicle_id,
                'brand' => $workOrder->vehicle?->brand,
                'model' => $workOrder->vehicle?->model,
                'production_year' => $workOrder->vehicle?->production_year,
                'vehicle_type' => $workOrder->vehicle?->vehicleType?->name,
                'odometer' => $workOrder->odometer,
            ],
            'current_complaint' => $this->stripPiiPatterns((string) $workOrder->complaint),
            'prior_service_history' => $priorWos->map(fn (WorkOrder $pw) => [
                'wo_number' => $pw->wo_number,
                'date' => $pw->created_at?->toDateString(),
                'odometer' => $pw->odometer,
                'complaint' => $this->stripPiiPatterns((string) $pw->complaint),
                'items' => $pw->items->pluck('item_name')->take(8)->values()->all(),
            ])->values()->all(),
        ];

        $provider = $this->resolveProvider();
        $advisory = $provider->generateWorkOrderAdvisory($sanitizedContext);

        $suggestion = AiAssistantSuggestion::withoutGlobalScopes()->create([
            'tenant_id' => $workOrder->tenant_id,
            'branch_id' => $workOrder->branch_id,
            'work_order_id' => $workOrder->id,
            'vehicle_id' => $workOrder->vehicle_id,
            'requested_by' => $actor->id,
            'provider' => $provider->providerName(),
            'is_advisory_only' => true,
            'sanitized_context_snapshot' => $sanitizedContext,
            'complaint_summary' => $advisory['complaint_summary'],
            'service_history_summary' => $advisory['service_history_summary'],
            'initial_inspection_suggestions' => $advisory['initial_inspection_suggestions'],
            'data_sources_used' => [
                'work_order_id' => $workOrder->id,
                'prior_work_order_ids' => $priorWos->pluck('id')->all(),
                'pii_stripped' => true,
            ],
            'incomplete_history_warning' => $priorWos->isEmpty(),
            'feedback_status' => 'pending',
        ]);

        $this->auditLogger->log(
            action: 'ai.advisory_generated',
            module: 'ai_assistant',
            entity: $suggestion,
            newValues: [
                'work_order_id' => $workOrder->id,
                'provider' => $suggestion->provider,
                'incomplete_history_warning' => $suggestion->incomplete_history_warning,
            ],
            branchId: $workOrder->branch_id,
        );

        return $suggestion;
    }

    public function recordFeedback(User $actor, AiAssistantSuggestion $suggestion, string $feedbackStatus, ?string $notes = null): AiAssistantSuggestion
    {
        if ((int) $actor->tenant_id !== (int) $suggestion->tenant_id || ! $actor->canAccessBranch($suggestion->branch_id)) {
            throw new AuthorizationException('Anda tidak berwenang memberikan feedback evaluasi AI pada cabang ini.');
        }

        if (! in_array($feedbackStatus, ['accepted', 'rejected', 'corrected'], true)) {
            throw ValidationException::withMessages([
                'feedback_status' => ['Status feedback AI harus berupa accepted, rejected, atau corrected.'],
            ]);
        }

        if ($feedbackStatus === 'corrected' && trim((string) $notes) === '') {
            throw ValidationException::withMessages([
                'feedback_notes' => ['Feedback koreksi wajib mencantumkan catatan perbaikan dari mekanik.'],
            ]);
        }

        $suggestion->update([
            'feedback_status' => $feedbackStatus,
            'feedback_by' => $actor->id,
            'feedback_notes' => $notes ? trim($notes) : null,
            'feedback_at' => now(),
        ]);

        $this->auditLogger->log(
            action: 'ai.advisory_feedback_recorded',
            module: 'ai_assistant',
            entity: $suggestion,
            newValues: [
                'feedback_status' => $feedbackStatus,
                'feedback_notes' => $suggestion->feedback_notes,
            ],
            branchId: $suggestion->branch_id,
        );

        return $suggestion->fresh();
    }

    private function resolveProvider(): AiAssistantProviderInterface
    {
        return app(SandboxRuleBasedAiProvider::class);
    }

    private function stripPiiPatterns(string $text): string
    {
        // Sensor pola email dan nomor telepon Indonesia/internasional sebelum konteks masuk ke AI provider
        $clean = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[EMAIL_REDACTED]', $text) ?? $text;
        $clean = preg_replace('/(?:\+62|62|0)8[0-9\-\s]{7,13}/', '[PHONE_REDACTED]', $clean) ?? $clean;

        return trim($clean);
    }
}
