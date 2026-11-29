<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\EstimateVersion;
use App\Models\MechanicWorkLog;
use App\Models\WorkOrder;
use App\Services\Estimate\EstimateApprovalService;
use App\Services\Estimate\EstimateService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EstimateWebController extends Controller
{
    public function __construct(
        private readonly EstimateService $estimateService,
        private readonly EstimateApprovalService $approvalService,
    ) {}

    public function store(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('createForWorkOrder', [Estimate::class, $workOrder]);

        $validated = $request->validate([
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'send_now' => ['nullable', 'boolean'],
        ]);

        $validated['send_now'] = $request->boolean('send_now', true);

        $version = $this->estimateService->createOrRevise($workOrder, $validated);

        return redirect()
            ->route('work-orders.show', [$workOrder, 'tab' => 'estimasi'])
            ->with('status', "Estimasi {$version->estimate->estimate_number} ({$version->version_code}) berhasil disusun.");
    }

    public function send(EstimateVersion $version): RedirectResponse
    {
        $estimate = Estimate::query()->findOrFail($version->estimate_id);
        $this->authorize('send', $estimate);

        $updated = $this->estimateService->sendVersion($version);

        return redirect()
            ->route('work-orders.show', [$estimate->work_order_id, 'tab' => 'approval'])
            ->with('status', "Estimasi {$estimate->estimate_number} ({$updated->version_code}) telah dikirim untuk persetujuan pelanggan.");
    }

    public function generateOtpLink(Request $request, EstimateVersion $version): RedirectResponse
    {
        $estimate = Estimate::query()->with(['customer', 'fleetCompany', 'vehicle', 'workOrder', 'tenant'])->findOrFail($version->estimate_id);
        $this->authorize('send', $estimate);

        $validated = $request->validate([
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_contact' => ['nullable', 'string', 'max:120'],
            'expires_in_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
        ]);

        $generated = $this->approvalService->generateOtpApprovalLink($version, $validated);

        $rawPhone = preg_replace('/[^0-9]/', '', (string) ($generated['token_model']->recipient_contact ?? '')) ?: '';
        if (str_starts_with($rawPhone, '0')) {
            $rawPhone = '62'.substr($rawPhone, 1);
        }

        $waMessage = "Halo {$generated['token_model']->recipient_name}, berikut rincian Estimasi Servis {$estimate->estimate_number} ({$version->version_code}) untuk kendaraan {$estimate->vehicle?->plate_number} sebesar ".Format::rupiah($version->grand_total)." di {$estimate->tenant?->name}.\n\n"
            ."Tautan Persetujuan: {$generated['approval_url']}\n"
            ."Kode OTP Verifikasi: *{$generated['plain_otp']}*\n"
            .'Berlaku hingga: '.Format::tanggalWaktu($generated['token_model']->expires_at);

        $waUrl = $rawPhone !== ''
            ? "https://wa.me/{$rawPhone}?text=".rawurlencode($waMessage)
            : null;

        return redirect()
            ->route('work-orders.show', [$estimate->work_order_id, 'tab' => 'approval'])
            ->with('status', 'Tautan persetujuan sementara dan kode OTP 6 digit berhasil dibuat.')
            ->with('otp_approval_link', $generated['approval_url'])
            ->with('otp_approval_code', $generated['plain_otp'])
            ->with('otp_whatsapp_url', $waUrl);
    }

    public function decidePortal(Request $request, EstimateVersion $version): RedirectResponse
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

        return redirect()
            ->route('work-orders.show', [$estimate->work_order_id, 'tab' => 'approval'])
            ->with('status', $approval->decision === 'approved'
                ? 'Estimasi servis telah berhasil Anda setujui.'
                : 'Penolakan estimasi servis telah dicatat.');
    }

    public function recordManualDecision(Request $request, EstimateVersion $version): RedirectResponse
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

        $this->approvalService->recordManualAdvisorDecision(
            actor: $request->user(),
            version: $version,
            data: $validated,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('work-orders.show', [$estimate->work_order_id, 'tab' => 'approval'])
            ->with('status', 'Konfirmasi persetujuan/penolakan manual pelanggan berhasil dicatat.');
    }

    public function convertFinding(Request $request, MechanicWorkLog $workLog): RedirectResponse
    {
        $workOrder = WorkOrder::query()->findOrFail($workLog->work_order_id);
        $this->authorize('createForWorkOrder', [Estimate::class, $workOrder]);

        $validated = $request->validate([
            'item_type' => ['required', Rule::in(['service', 'sparepart', 'additional_fee'])],
            'item_name' => ['required', 'string', 'max:180'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $version = $this->estimateService->convertMechanicFindingToRevision($workLog, [
            'additional_items' => [[
                'item_type' => $validated['item_type'],
                'item_name' => $validated['item_name'],
                'qty' => (float) $validated['qty'],
                'unit_price' => (float) $validated['unit_price'],
            ]],
            'revision_reason' => $validated['revision_reason'] ?? null,
            'send_now' => true,
        ]);

        return redirect()
            ->route('work-orders.show', [$workOrder, 'tab' => 'estimasi'])
            ->with('status', "Temuan mekanik berhasil dikonversi menjadi revisi estimasi {$version->version_code} dan dikirim untuk persetujuan baru.");
    }
}
