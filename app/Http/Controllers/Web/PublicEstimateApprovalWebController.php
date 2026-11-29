<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Estimate\EstimateApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicEstimateApprovalWebController extends Controller
{
    public function __construct(
        private readonly EstimateApprovalService $approvalService,
    ) {}

    public function show(string $token): View
    {
        $tokenModel = $this->approvalService->resolvePublicToken($token);

        return view('estimates.public-approval', [
            'plainToken' => $token,
            'tokenModel' => $tokenModel,
            'estimate' => $tokenModel->estimate,
            'version' => $tokenModel->estimateVersion,
        ]);
    }

    public function verifyOtp(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'otp_code' => ['required', 'string', 'size:6'],
        ]);

        $this->approvalService->verifyPublicOtp($token, $validated['otp_code']);

        return redirect()
            ->route('public.estimate-approval.show', $token)
            ->with('status', 'Kode OTP berhasil diverifikasi. Silakan tinjau rincian biaya dan berikan keputusan Anda.');
    }

    public function decide(Request $request, string $token): RedirectResponse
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

        return redirect()
            ->route('public.estimate-approval.show', $token)
            ->with('status', $approval->decision === 'approved'
                ? 'Terima kasih! Estimasi servis telah berhasil disetujui.'
                : 'Keputusan penolakan estimasi telah dicatat oleh bengkel.');
    }
}
