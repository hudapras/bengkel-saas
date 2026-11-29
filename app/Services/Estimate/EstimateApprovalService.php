<?php

namespace App\Services\Estimate;

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Models\EstimateApproval;
use App\Models\EstimateApprovalToken;
use App\Models\EstimateTierApproval;
use App\Models\EstimateVersion;
use App\Models\FleetApprovalTier;
use App\Models\FleetCompany;
use App\Models\FleetUser;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Models\WorkOrderStatusHistory;
use App\Services\AuditLogger;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EstimateApprovalService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EstimateService $estimateService,
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Menerbitkan tautan sementara bertoken acak kriptografis + kode OTP 6 digit yang disimpan ter-hash.
     *
     * @param  array<string, mixed>  $data
     * @return array{token_model: EstimateApprovalToken, approval_url: string, plain_token: string, plain_otp: string}
     */
    public function generateOtpApprovalLink(EstimateVersion $version, array $data = []): array
    {
        if ($version->status === 'draft') {
            $version = $this->estimateService->sendVersion($version);
        }

        return DB::transaction(function () use ($version, $data): array {
            $lockedVer = EstimateVersion::withoutGlobalScopes()->lockForUpdate()->findOrFail($version->id);
            $lockedEst = Estimate::withoutGlobalScopes()->with(['customer', 'fleetCompany'])->lockForUpdate()->findOrFail($lockedVer->estimate_id);

            if ($lockedVer->status !== 'sent' || (int) $lockedEst->current_version_id !== (int) $lockedVer->id) {
                throw ValidationException::withMessages([
                    'version' => ['Tautan OTP hanya dapat diterbitkan untuk versi estimasi aktif yang berstatus Menunggu Persetujuan.'],
                ]);
            }

            EstimateApprovalToken::withoutGlobalScopes()
                ->where('estimate_id', $lockedEst->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $plainToken = Str::random(64);
            $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $expiresHours = max(1, min(168, (int) ($data['expires_in_hours'] ?? 24)));

            $isFleet = $lockedEst->fleet_company_id !== null;
            $defaultName = $isFleet
                ? ($lockedEst->fleetCompany?->name ?? 'PIC Armada')
                : ($lockedEst->customer?->name ?? 'Pelanggan');
            $defaultContact = $isFleet
                ? ($lockedEst->fleetCompany?->phone ?? $lockedEst->fleetCompany?->email)
                : ($lockedEst->customer?->phone ?? $lockedEst->customer?->email);

            $actor = $this->tenantContext->user();

            $tokenModel = EstimateApprovalToken::query()->create([
                'tenant_id' => $lockedEst->tenant_id,
                'branch_id' => $lockedEst->branch_id,
                'estimate_id' => $lockedEst->id,
                'estimate_version_id' => $lockedVer->id,
                'token_hash' => hash('sha256', $plainToken),
                'otp_hash' => Hash::make($plainOtp),
                'recipient_type' => $isFleet ? 'fleet_pic' : 'customer',
                'recipient_name' => $data['recipient_name'] ?? $defaultName,
                'recipient_contact' => $data['recipient_contact'] ?? $defaultContact,
                'attempt_count' => 0,
                'max_attempts' => 5,
                'expires_at' => now()->addHours($expiresHours),
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->log(
                action: 'estimate.otp_link_generated',
                module: 'estimates',
                entity: $tokenModel,
                newValues: [
                    'estimate_number' => $lockedEst->estimate_number,
                    'version_code' => $lockedVer->version_code,
                    'recipient_type' => $tokenModel->recipient_type,
                    'recipient_name' => $tokenModel->recipient_name,
                    'expires_at' => $tokenModel->expires_at?->toIso8601String(),
                ],
                branchId: $lockedEst->branch_id,
            );

            return [
                'token_model' => $tokenModel,
                'approval_url' => url("/approval/{$plainToken}"),
                'plain_token' => $plainToken,
                'plain_otp' => $plainOtp,
            ];
        });
    }

    public function resolvePublicToken(string $plainToken): EstimateApprovalToken
    {
        return EstimateApprovalToken::withoutGlobalScopes()
            ->with([
                'estimate.tenant',
                'estimate.branch',
                'estimate.customer',
                'estimate.fleetCompany',
                'estimate.vehicle',
                'estimate.workOrder',
                'estimateVersion.items',
            ])
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();
    }

    public function verifyPublicOtp(string $plainToken, string $otpCode): EstimateApprovalToken
    {
        $token = $this->resolvePublicToken($plainToken);
        $this->assertTokenUsable($token);

        if (! Hash::check(trim($otpCode), $token->otp_hash)) {
            EstimateApprovalToken::withoutGlobalScopes()
                ->whereKey($token->id)
                ->increment('attempt_count');

            $updated = $token->fresh();
            $remaining = max(0, $updated->max_attempts - $updated->attempt_count);

            throw ValidationException::withMessages([
                'otp_code' => $remaining > 0
                    ? ["Kode OTP tidak sesuai. Sisa kesempatan percobaan: {$remaining} kali."]
                    : ['Kode OTP salah dan batas maksimum percobaan telah terlampaui. Tautan ini telah dikunci.'],
            ]);
        }

        $token->update([
            'otp_verified_at' => $token->otp_verified_at ?? now(),
        ]);

        return $token->fresh([
            'estimate.tenant',
            'estimate.branch',
            'estimate.customer',
            'estimate.vehicle',
            'estimate.workOrder',
            'estimateVersion.items',
        ]);
    }

    public function decideViaOtpLink(
        string $plainToken,
        string $decision,
        ?string $otpCode = null,
        ?string $notes = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): EstimateApproval {
        $token = $this->resolvePublicToken($plainToken);
        $this->assertTokenUsable($token);

        if ($token->otp_verified_at === null) {
            if ($otpCode === null || trim($otpCode) === '') {
                throw ValidationException::withMessages([
                    'otp_code' => ['Kode OTP wajib diverifikasi terlebih dahulu sebelum menyetujui atau menolak estimasi.'],
                ]);
            }

            $token = $this->verifyPublicOtp($plainToken, $otpCode);
        }

        if ($token->recipient_type === 'fleet_pic' && $decision === 'approved') {
            $requiredTiers = $this->resolveRequiredFleetTiers($token->estimate->fleet_company_id, (float) $token->estimateVersion->grand_total);
            if ($requiredTiers->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'tier' => ['Perusahaan armada ini mewajibkan Persetujuan Bertingkat (Multi-Tier Approval) melalui Portal Pejabat Armada terkait dan tidak dapat dilompati melalui satu tautan tunggal.'],
                ]);
            }

            $this->assertWithinFleetApprovalLimit($token->estimate->fleet_company_id, (float) $token->estimateVersion->grand_total);
        }

        return $this->tenantContext->withoutScope(function () use ($token, $decision, $notes, $ipAddress, $userAgent): EstimateApproval {
            return DB::transaction(function () use ($token, $decision, $notes, $ipAddress, $userAgent): EstimateApproval {
                $lockedToken = EstimateApprovalToken::withoutGlobalScopes()->lockForUpdate()->findOrFail($token->id);
                $this->assertTokenUsable($lockedToken);

                $lockedToken->update(['used_at' => now()]);

                return $this->applyDecisionInternal(
                    versionId: $lockedToken->estimate_version_id,
                    decision: $decision,
                    channel: 'otp_link',
                    confirmationMedia: 'otp_web',
                    approverName: $lockedToken->recipient_name,
                    approverRoleLabel: $lockedToken->recipient_type === 'fleet_pic' ? 'PIC Armada (OTP)' : 'Pelanggan (OTP)',
                    approverContact: $lockedToken->recipient_contact,
                    approvedByUserId: null,
                    recordedByUserId: null,
                    tokenId: $lockedToken->id,
                    notes: $notes,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            });
        });
    }

    /**
     * Keputusan persetujuan/penolakan melalui Portal Pelanggan / Portal Fleet Manager terautentikasi (mendukung Multi-Tier Approval Phase 4C).
     */
    public function decideViaPortal(
        User $actor,
        EstimateVersion $version,
        string $decision,
        ?string $notes = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): EstimateApproval {
        $estimate = Estimate::withoutGlobalScopes()->findOrFail($version->estimate_id);

        if ((int) $estimate->tenant_id !== (int) $actor->tenant_id || ! $actor->hasPermissionTo('estimates.approve')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk memberikan persetujuan estimasi ini.');
        }

        $fleetUser = null;
        if ($estimate->fleet_company_id !== null) {
            $fleetUser = FleetUser::withoutGlobalScopes()
                ->where('fleet_company_id', $estimate->fleet_company_id)
                ->where('user_id', $actor->id)
                ->first();

            $matchesCompany = (int) $actor->fleet_company_id === (int) $estimate->fleet_company_id
                || ($fleetUser !== null && $fleetUser->is_active);

            if (! $actor->isFleetManager() || ! $matchesCompany) {
                throw new AuthorizationException('Estimasi kendaraan armada perusahaan hanya dapat disetujui oleh PIC Fleet Manager terkait.');
            }

            if ($fleetUser !== null && (! $fleetUser->is_active || ! $fleetUser->can_approve_estimate)) {
                throw new AuthorizationException('Akun PIC Armada Anda tidak memiliki wewenang persetujuan estimasi (hanya akses pantau/driver).');
            }

            if ($fleetUser && $fleetUser->fleet_division_id !== null) {
                $veh = Vehicle::withoutGlobalScopes()->find($estimate->vehicle_id);
                if ($veh && $veh->fleet_division_id !== null && (int) $veh->fleet_division_id !== (int) $fleetUser->fleet_division_id) {
                    throw new AuthorizationException('Anda hanya berwenang memberikan keputusan estimasi pada unit divisi armada Anda sendiri.');
                }
            }

            $channel = 'fleet_portal';
            $roleLabel = 'Fleet Manager (Portal)';
        } elseif ($actor->isCustomer()) {
            if ($actor->customer_id === null || (int) $actor->customer_id !== (int) $estimate->customer_id) {
                throw new AuthorizationException('Anda hanya dapat menyetujui estimasi untuk kendaraan milik Anda sendiri.');
            }

            $channel = 'customer_portal';
            $roleLabel = 'Pelanggan (Portal)';
        } else {
            if (! $actor->canAccessBranch($estimate->branch_id)) {
                throw new AuthorizationException('Anda tidak memiliki akses pada cabang estimasi ini.');
            }
            $channel = 'customer_portal';
            $roleLabel = $actor->primaryRole()?->name ?? 'Manajemen';
        }

        return DB::transaction(function () use ($actor, $version, $estimate, $fleetUser, $decision, $channel, $roleLabel, $notes, $ipAddress, $userAgent): EstimateApproval {
            if ($estimate->fleet_company_id !== null) {
                $requiredTiers = $this->resolveRequiredFleetTiers($estimate->fleet_company_id, (float) $version->grand_total);
                if ($requiredTiers->isNotEmpty()) {
                    return $this->applyMultiTierFleetDecisionInternal(
                        actor: $actor,
                        fleetUser: $fleetUser,
                        versionId: $version->id,
                        requiredTiers: $requiredTiers,
                        decision: $decision,
                        notes: $notes,
                        ipAddress: $ipAddress,
                        userAgent: $userAgent,
                    );
                }

                if ($decision === 'approved') {
                    $this->assertWithinFleetApprovalLimit($estimate->fleet_company_id, (float) $version->grand_total, $fleetUser);
                }
            }

            return $this->applyDecisionInternal(
                versionId: $version->id,
                decision: $decision,
                channel: $channel,
                confirmationMedia: 'portal',
                approverName: $actor->name,
                approverRoleLabel: $roleLabel,
                approverContact: $actor->phone ?: $actor->email,
                approvedByUserId: $actor->id,
                recordedByUserId: $actor->id,
                tokenId: null,
                notes: $notes,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordManualAdvisorDecision(
        User $actor,
        EstimateVersion $version,
        array $data,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): EstimateApproval {
        $estimate = Estimate::withoutGlobalScopes()->findOrFail($version->estimate_id);

        if (empty(trim((string) ($data['notes'] ?? '')))) {
            throw ValidationException::withMessages([
                'notes' => ['Konfirmasi manual oleh Service Advisor wajib menyertakan catatan bukti persetujuan/penolakan.'],
            ]);
        }

        if ($estimate->fleet_company_id !== null && ($data['decision'] ?? '') === 'approved') {
            $requiredTiers = $this->resolveRequiredFleetTiers($estimate->fleet_company_id, (float) $version->grand_total);
            if ($requiredTiers->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'tier' => ['Perusahaan armada ini menerapkan Persetujuan Bertingkat (Multi-Tier Approval) yang tidak dapat dilompati melalui pencatatan manual satu langkah.'],
                ]);
            }

            $this->assertWithinFleetApprovalLimit($estimate->fleet_company_id, (float) $version->grand_total);
        }

        return DB::transaction(fn () => $this->applyDecisionInternal(
            versionId: $version->id,
            decision: (string) $data['decision'],
            channel: 'sa_manual',
            confirmationMedia: (string) ($data['confirmation_media'] ?? 'in_person'),
            approverName: trim((string) $data['approver_name']),
            approverRoleLabel: $estimate->fleet_company_id ? 'PIC Armada (Konfirmasi SA)' : 'Pelanggan (Konfirmasi SA)',
            approverContact: $data['approver_contact'] ?? null,
            approvedByUserId: null,
            recordedByUserId: $actor->id,
            tokenId: null,
            notes: trim((string) $data['notes']),
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        ));
    }

    /**
     * Menentukan daftar level persetujuan bertingkat (berurutan mulai dari tier terendah hingga tier yang mencakup grand_total).
     *
     * @return Collection<int, FleetApprovalTier>
     */
    public function resolveRequiredFleetTiers(?int $fleetCompanyId, float $grandTotal): Collection
    {
        if (! $fleetCompanyId) {
            return collect();
        }

        $tiers = FleetApprovalTier::withoutGlobalScopes()
            ->where('fleet_company_id', $fleetCompanyId)
            ->where('is_active', true)
            ->orderBy('tier_level')
            ->get()
            ->values();

        if ($tiers->isEmpty()) {
            return collect();
        }

        $maxIdx = 0;
        foreach ($tiers as $idx => $tier) {
            if ($idx === 0) {
                continue;
            }

            $prev = $tiers[$idx - 1];
            $exceedsPrevCeiling = $prev->max_amount !== null && $grandTotal > (float) $prev->max_amount;
            $reachesTierFloor = (float) $tier->min_amount > 0 && $grandTotal >= (float) $tier->min_amount;

            if ($exceedsPrevCeiling || $reachesTierFloor) {
                $maxIdx = $idx;
            }
        }

        return $tiers->slice(0, $maxIdx + 1)->values();
    }

    /**
     * @param  Collection<int, FleetApprovalTier>  $requiredTiers
     */
    private function applyMultiTierFleetDecisionInternal(
        User $actor,
        ?FleetUser $fleetUser,
        int $versionId,
        Collection $requiredTiers,
        string $decision,
        ?string $notes,
        ?string $ipAddress,
        ?string $userAgent,
    ): EstimateApproval {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => ['Keputusan harus berupa approved (setuju) atau rejected (tolak).'],
            ]);
        }

        if ($decision === 'rejected' && ($notes === null || trim($notes) === '')) {
            throw ValidationException::withMessages([
                'notes' => ['Penolakan estimasi wajib menyertakan alasan atau catatan penolakan.'],
            ]);
        }

        $lockedVer = EstimateVersion::withoutGlobalScopes()->lockForUpdate()->findOrFail($versionId);
        $lockedEst = Estimate::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedVer->estimate_id);
        $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedVer->work_order_id);

        if ((int) $lockedEst->current_version_id !== (int) $lockedVer->id || $lockedVer->status !== 'sent') {
            throw ValidationException::withMessages([
                'version' => ['Versi estimasi ini tidak berada dalam status aktif Menunggu Persetujuan.'],
            ]);
        }

        $grandTotal = (float) $lockedVer->grand_total;
        $highestTier = $requiredTiers->last();

        if ($decision === 'approved' && $highestTier->max_amount !== null && $grandTotal > (float) $highestTier->max_amount) {
            throw ValidationException::withMessages([
                'grand_total' => [
                    'Nilai estimasi (Rp '.number_format($grandTotal, 0, ',', '.').') melebihi plafon tertinggi persetujuan bertingkat perusahaan armada (Rp '.number_format((float) $highestTier->max_amount, 0, ',', '.').').',
                ],
            ]);
        }

        $approvedByLevel = EstimateTierApproval::withoutGlobalScopes()
            ->where('estimate_version_id', $lockedVer->id)
            ->where('decision', 'approved')
            ->get()
            ->keyBy('tier_level');

        /** @var FleetApprovalTier|null $nextTier */
        $nextTier = $requiredTiers->first(fn (FleetApprovalTier $t) => ! $approvedByLevel->has((int) $t->tier_level));
        if (! $nextTier) {
            throw ValidationException::withMessages([
                'tier' => ['Seluruh tahapan persetujuan untuk versi estimasi ini telah selesai.'],
            ]);
        }

        if ($nextTier->approver_user_id !== null && (int) $nextTier->approver_user_id !== (int) $actor->id) {
            throw new AuthorizationException(
                "Estimasi sedang menunggu persetujuan Tahap {$nextTier->tier_level} ({$nextTier->tier_name}). Anda tidak dapat melompati urutan level persetujuan atau menyetujui atas nama pejabat lain."
            );
        }

        if ($nextTier->approver_user_id === null) {
            if ($approvedByLevel->contains(fn (EstimateTierApproval $ta) => (int) $ta->approved_by_user_id === (int) $actor->id)) {
                throw new AuthorizationException(
                    "Anda telah memberikan persetujuan pada tahap sebelumnya. Tahap {$nextTier->tier_level} ({$nextTier->tier_name}) wajib disetujui oleh pejabat level berikutnya."
                );
            }

            if ($decision === 'approved' && (int) $nextTier->tier_level === (int) $highestTier->tier_level) {
                if ($fleetUser && $fleetUser->approval_limit !== null && $grandTotal > (float) $fleetUser->approval_limit) {
                    throw ValidationException::withMessages([
                        'grand_total' => [
                            'Nilai estimasi (Rp '.number_format($grandTotal, 0, ',', '.').') melebihi batas otorisasi personal Anda untuk tahap akhir ini.',
                        ],
                    ]);
                }
            }
        }

        EstimateTierApproval::withoutGlobalScopes()->create([
            'tenant_id' => $lockedEst->tenant_id,
            'fleet_company_id' => $lockedEst->fleet_company_id,
            'estimate_id' => $lockedEst->id,
            'estimate_version_id' => $lockedVer->id,
            'fleet_approval_tier_id' => $nextTier->id,
            'tier_level' => $nextTier->tier_level,
            'tier_name_snapshot' => $nextTier->tier_name,
            'approved_by_user_id' => $actor->id,
            'approver_name' => $actor->name,
            'decision' => $decision,
            'amount_snapshot' => $lockedVer->grand_total,
            'notes' => $notes,
            'ip_address' => $ipAddress,
            'decided_at' => now(),
        ]);

        $hasRemainingTiers = $decision === 'approved' && ($approvedByLevel->count() + 1 < $requiredTiers->count());

        if ($hasRemainingTiers) {
            $approval = EstimateApproval::withoutGlobalScopes()->create([
                'tenant_id' => $lockedEst->tenant_id,
                'branch_id' => $lockedEst->branch_id,
                'work_order_id' => $lockedWo->id,
                'estimate_id' => $lockedEst->id,
                'estimate_version_id' => $lockedVer->id,
                'token_id' => null,
                'decision' => 'approved',
                'channel' => 'fleet_portal',
                'confirmation_media' => 'portal',
                'approved_by_user_id' => $actor->id,
                'recorded_by_user_id' => $actor->id,
                'approver_name' => $actor->name,
                'approver_role_label' => "Tahap {$nextTier->tier_level}/{$requiredTiers->count()}: {$nextTier->tier_name}",
                'approver_contact' => $actor->phone ?: $actor->email,
                'total_amount_snapshot' => $lockedVer->grand_total,
                'notes' => $notes,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
                'decided_at' => now(),
            ]);

            WorkOrderStatusHistory::withoutGlobalScopes()->create([
                'tenant_id' => $lockedWo->tenant_id,
                'branch_id' => $lockedWo->branch_id,
                'work_order_id' => $lockedWo->id,
                'previous_status' => $lockedWo->status,
                'new_status' => $lockedWo->status,
                'changed_by' => $actor->id,
                'changed_at' => now(),
                'notes' => "Persetujuan Bertingkat Tahap {$nextTier->tier_level}/{$requiredTiers->count()} ({$nextTier->tier_name}) disetujui oleh {$actor->name}; menunggu persetujuan tahap berikutnya.",
                'reference_type' => EstimateApproval::class,
                'reference_id' => $approval->id,
            ]);

            $this->auditLogger->log(
                action: 'estimate.tier_approved',
                module: 'estimates',
                entity: $approval,
                newValues: [
                    'estimate_number' => $lockedEst->estimate_number,
                    'version_code' => $lockedVer->version_code,
                    'tier_level' => $nextTier->tier_level,
                    'required_tiers_count' => $requiredTiers->count(),
                    'approver_name' => $actor->name,
                ],
                branchId: $lockedEst->branch_id,
            );

            return $approval->fresh(['estimate', 'estimateVersion']);
        }

        return $this->applyDecisionInternal(
            versionId: $lockedVer->id,
            decision: $decision,
            channel: 'fleet_portal',
            confirmationMedia: 'portal',
            approverName: $actor->name,
            approverRoleLabel: "Tahap {$nextTier->tier_level}/{$requiredTiers->count()}: {$nextTier->tier_name} (Final)",
            approverContact: $actor->phone ?: $actor->email,
            approvedByUserId: $actor->id,
            recordedByUserId: $actor->id,
            tokenId: null,
            notes: $notes,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    private function applyDecisionInternal(
        int $versionId,
        string $decision,
        string $channel,
        string $confirmationMedia,
        string $approverName,
        string $approverRoleLabel,
        ?string $approverContact,
        ?int $approvedByUserId,
        ?int $recordedByUserId,
        ?int $tokenId,
        ?string $notes,
        ?string $ipAddress,
        ?string $userAgent,
    ): EstimateApproval {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => ['Keputusan harus berupa approved (setuju) atau rejected (tolak).'],
            ]);
        }

        if ($decision === 'rejected' && ($notes === null || trim($notes) === '')) {
            throw ValidationException::withMessages([
                'notes' => ['Penolakan estimasi wajib menyertakan alasan atau catatan penolakan.'],
            ]);
        }

        $lockedVer = EstimateVersion::withoutGlobalScopes()->lockForUpdate()->findOrFail($versionId);
        $lockedEst = Estimate::withoutGlobalScopes()->with('tenant')->lockForUpdate()->findOrFail($lockedVer->estimate_id);
        $lockedWo = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedVer->work_order_id);

        if ((int) $lockedEst->current_version_id !== (int) $lockedVer->id) {
            throw ValidationException::withMessages([
                'version' => ['Versi estimasi ini sudah digantikan oleh versi revisi yang lebih baru.'],
            ]);
        }

        if ($lockedVer->status !== 'sent') {
            throw ValidationException::withMessages([
                'version' => ['Versi estimasi ini tidak berada dalam status Menunggu Persetujuan.'],
            ]);
        }

        EstimateApprovalToken::withoutGlobalScopes()
            ->where('estimate_version_id', $lockedVer->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $approval = EstimateApproval::withoutGlobalScopes()->create([
            'tenant_id' => $lockedEst->tenant_id,
            'branch_id' => $lockedEst->branch_id,
            'work_order_id' => $lockedWo->id,
            'estimate_id' => $lockedEst->id,
            'estimate_version_id' => $lockedVer->id,
            'token_id' => $tokenId,
            'decision' => $decision,
            'channel' => $channel,
            'confirmation_media' => $confirmationMedia,
            'approved_by_user_id' => $approvedByUserId,
            'recorded_by_user_id' => $recordedByUserId,
            'approver_name' => $approverName,
            'approver_role_label' => $approverRoleLabel,
            'approver_contact' => $approverContact,
            'total_amount_snapshot' => $lockedVer->grand_total,
            'notes' => $notes,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
            'decided_at' => now(),
        ]);

        if ($decision === 'approved') {
            $lockedVer->update([
                'status' => 'approved',
                'decided_at' => now(),
            ]);

            $lockedVer->items()->update(['approval_status' => 'approved']);

            $woItemIds = $lockedVer->items()
                ->whereNotNull('work_order_item_id')
                ->pluck('work_order_item_id')
                ->all();

            if ($woItemIds !== []) {
                WorkOrderItem::withoutGlobalScopes()
                    ->whereIn('id', $woItemIds)
                    ->update(['is_approved' => true]);
            }

            $lockedEst->update([
                'status' => EstimateStatus::Approved->value,
                'approved_version_id' => $lockedVer->id,
            ]);

            $lockedWo->update([
                'has_approved_estimate' => true,
            ]);

            $this->inventoryService->reserveApprovedWorkOrderParts($lockedWo, $lockedVer->id);

            $historyNote = "Estimasi {$lockedEst->estimate_number} ({$lockedVer->version_code}) DISETUJUI oleh {$approverName} ({$approverRoleLabel}) melalui {$channel}.";
        } else {
            $lockedVer->update([
                'status' => 'rejected',
                'decided_at' => now(),
            ]);

            $lockedVer->items()
                ->where('approval_status', 'pending')
                ->update(['approval_status' => 'rejected']);

            $pendingWoItemIds = $lockedVer->items()
                ->where('approval_status', 'rejected')
                ->whereNotNull('work_order_item_id')
                ->pluck('work_order_item_id')
                ->all();

            if ($pendingWoItemIds !== []) {
                WorkOrderItem::withoutGlobalScopes()
                    ->whereIn('id', $pendingWoItemIds)
                    ->where('is_approved', false)
                    ->where('is_additional', true)
                    ->update(['work_status' => 'cancelled']);
            }

            if ($lockedEst->approved_version_id !== null) {
                $lockedEst->update(['status' => EstimateStatus::Approved->value]);
                $lockedWo->update(['has_approved_estimate' => true]);
                $historyNote = "Revisi estimasi {$lockedEst->estimate_number} ({$lockedVer->version_code}) DITOLAK oleh {$approverName}; pekerjaan kembali mengacu pada versi terdahulu yang telah disetujui.";
            } else {
                $lockedEst->update(['status' => EstimateStatus::Rejected->value]);
                $lockedWo->update(['has_approved_estimate' => false]);
                $historyNote = "Estimasi {$lockedEst->estimate_number} ({$lockedVer->version_code}) DITOLAK oleh {$approverName}: {$notes}";
            }
        }

        WorkOrderStatusHistory::withoutGlobalScopes()->create([
            'tenant_id' => $lockedWo->tenant_id,
            'branch_id' => $lockedWo->branch_id,
            'work_order_id' => $lockedWo->id,
            'previous_status' => $lockedWo->status,
            'new_status' => $lockedWo->status,
            'changed_by' => $recordedByUserId ?? $approvedByUserId,
            'changed_at' => now(),
            'notes' => $historyNote,
            'reference_type' => EstimateApproval::class,
            'reference_id' => $approval->id,
        ]);

        $hadTenant = $this->tenantContext->hasTenant();
        if (! $hadTenant && $lockedEst->tenant) {
            $this->tenantContext->setTenant($lockedEst->tenant);
        }

        try {
            $this->auditLogger->log(
                action: $decision === 'approved' ? 'estimate.approved' : 'estimate.rejected',
                module: 'estimates',
                entity: $approval,
                newValues: [
                    'estimate_number' => $lockedEst->estimate_number,
                    'version_code' => $lockedVer->version_code,
                    'decision' => $decision,
                    'channel' => $channel,
                    'approver_name' => $approverName,
                    'total_amount_snapshot' => $lockedVer->grand_total,
                ],
                branchId: $lockedEst->branch_id,
            );
        } finally {
            if (! $hadTenant) {
                $this->tenantContext->clear();
            }
        }

        return $approval->fresh(['estimate', 'estimateVersion']);
    }

    private function assertTokenUsable(EstimateApprovalToken $token): void
    {
        if ($token->revoked_at !== null) {
            throw ValidationException::withMessages([
                'token' => ['Tautan persetujuan ini sudah tidak berlaku karena telah digantikan versi estimasi terbaru.'],
            ]);
        }

        if ($token->used_at !== null) {
            throw ValidationException::withMessages([
                'token' => ['Tautan persetujuan ini sudah pernah digunakan dan tidak dapat dipakai ulang.'],
            ]);
        }

        if ($token->isExpired()) {
            throw ValidationException::withMessages([
                'token' => ['Masa berlaku tautan persetujuan telah berakhir. Silakan minta tautan baru ke Service Advisor.'],
            ]);
        }

        if ($token->isLockedOut()) {
            throw ValidationException::withMessages([
                'otp_code' => ['Tautan ini telah dikunci karena melampaui batas percobaan kode OTP.'],
            ]);
        }
    }

    private function assertWithinFleetApprovalLimit(?int $fleetCompanyId, float $grandTotal, ?FleetUser $fleetUser = null): void
    {
        if (! $fleetCompanyId) {
            return;
        }

        if ($fleetUser && $fleetUser->approval_limit !== null && $grandTotal > (float) $fleetUser->approval_limit) {
            throw ValidationException::withMessages([
                'grand_total' => [
                    'Nilai estimasi (Rp '.number_format($grandTotal, 0, ',', '.').') melebihi batas otorisasi personal PIC Armada Anda (Rp '.number_format((float) $fleetUser->approval_limit, 0, ',', '.').').',
                ],
            ]);
        }

        $fleet = FleetCompany::withoutGlobalScopes()->find($fleetCompanyId);
        if ($fleet && $fleet->approval_limit_amount !== null && $grandTotal > (float) $fleet->approval_limit_amount) {
            throw ValidationException::withMessages([
                'grand_total' => [
                    'Nilai estimasi (Rp '.number_format($grandTotal, 0, ',', '.').') melebihi batas otorisasi persetujuan PIC Armada (Rp '.number_format((float) $fleet->approval_limit_amount, 0, ',', '.').').',
                ],
            ]);
        }
    }
}
