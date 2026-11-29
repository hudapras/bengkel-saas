<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DocumentSequence;
use App\Support\TenantContext;

class DocumentSequenceService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function nextNumber(string $docType, ?int $branchId = null, ?string $customPrefix = null): string
    {
        $tenantId = (int) $this->tenantContext->tenantId();
        $resolvedBranchId = (int) ($branchId ?? $this->tenantContext->branchId() ?? 0);
        $period = now()->format('Ym');

        $sequence = DocumentSequence::query()
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $resolvedBranchId)
            ->where('doc_type', $docType)
            ->where('period', $period)
            ->lockForUpdate()
            ->first();

        if (! $sequence) {
            $sequence = DocumentSequence::query()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $resolvedBranchId,
                'doc_type' => $docType,
                'period' => $period,
                'last_sequence' => 1,
            ]);
            $next = 1;
        } else {
            $next = $sequence->last_sequence + 1;
            $sequence->update(['last_sequence' => $next]);
        }

        $branchCode = 'GEN';
        if ($resolvedBranchId > 0) {
            $code = $this->tenantContext->withoutScope(
                fn () => Branch::withoutTenantScope()->whereKey($resolvedBranchId)->value('branch_code')
            );
            if ($code) {
                $branchCode = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $code)) ?: 'BR';
            }
        }

        $prefix = strtoupper($customPrefix ?: $docType);

        return sprintf('%s-%s-%s-%04d', $prefix, $branchCode, $period, $next);
    }
}
