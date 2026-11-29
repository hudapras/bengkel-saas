<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Estimate\EstimateApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicEstimateApprovalApiController extends ApiController
{
    public function __construct(
        private readonly EstimateApprovalService $approvalService,
    ) {}

    public function show(string $token): JsonResponse
    {
        $tokenModel = $this->approvalService->resolvePublicToken($token);
        $ver = $tokenModel->estimateVersion;
        $est = $tokenModel->estimate;

        return $this->success([
            'workshop_name' => $est->tenant?->name,
            'branch_name' => $est->branch?->name,
            'wo_number' => $est->workOrder?->wo_number,
            'estimate_number' => $est->estimate_number,
            'version_code' => $ver->version_code,
            'version_status' => $ver->status,
            'vehicle' => [
                'plate_number' => $est->vehicle?->plate_number,
                'brand' => $est->vehicle?->brand,
                'model' => $est->vehicle?->model,
            ],
            'recipient_name' => $tokenModel->recipient_name,
            'recipient_type' => $tokenModel->recipient_type,
            'otp_verified' => $tokenModel->otp_verified_at !== null,
            'is_usable' => $tokenModel->isUsable() && $ver->status === 'sent',
            'expires_at' => $tokenModel->expires_at?->toIso8601String(),
            'totals' => [
                'subtotal_services' => (float) $ver->subtotal_services,
                'subtotal_parts' => (float) $ver->subtotal_parts,
                'additional_fees' => (float) $ver->additional_fees,
                'discount_amount' => (float) $ver->discount_amount,
                'tax_amount' => (float) $ver->tax_amount,
                'grand_total' => (float) $ver->grand_total,
            ],
            'customer_notes' => $ver->customer_notes,
            'revision_reason' => $ver->revision_reason,
            'items' => $ver->items->map(fn ($it) => [
                'item_type' => $it->item_type,
                'item_name' => $it->item_name,
                'description' => $it->description,
                'qty' => (float) $it->qty,
                'unit_price' => (float) $it->unit_price,
                'discount_amount' => (float) $it->discount_amount,
                'tax_amount' => (float) $it->tax_amount,
                'subtotal' => (float) $it->subtotal,
                'is_additional' => (bool) $it->is_additional,
            ])->values(),
        ], 'Rincian tautan persetujuan estimasi berhasil dimuat.');
    }

    public function verifyOtp(Request $request, string $token): JsonResponse
    {
        $validated = $request->validate([
            'otp_code' => ['required', 'string', 'size:6'],
        ]);

        $verified = $this->approvalService->verifyPublicOtp($token, $validated['otp_code']);

        return $this->success([
            'otp_verified' => true,
            'otp_verified_at' => $verified->otp_verified_at?->toIso8601String(),
        ], 'Kode OTP berhasil diverifikasi. Silakan pilih Setujui atau Tolak estimasi.');
    }

    public function decide(Request $request, string $token): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'otp_code' => ['nullable', 'string', 'size:6'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $approval = $this->approvalService->decideViaOtpLink(
            plainToken: $token,
            decision: $validated['decision'],
            otpCode: $validated['otp_code'] ?? null,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->success([
            'approval_uuid' => $approval->uuid,
            'decision' => $approval->decision,
            'decided_at' => $approval->decided_at?->toIso8601String(),
        ], $approval->decision === 'approved' ? 'Terima kasih, estimasi servis telah disetujui.' : 'Penolakan estimasi telah dicatat.');
    }
}
