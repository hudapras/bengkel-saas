<?php

namespace App\Services\Notification;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\EstimateVersion;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkshopNotification;
use App\Services\AuditLogger;
use App\Support\Format;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

class NotificationService
{
    public const EVENT_BOOKING_CONFIRMED = 'booking_confirmed';

    public const EVENT_DP_VERIFIED = 'dp_verified';

    public const EVENT_ESTIMATE_SENT = 'estimate_sent';

    public const EVENT_ADDITIONAL_WORK = 'additional_work_requested';

    public const EVENT_READY_FOR_PICKUP = 'ready_for_pickup';

    public const EVENT_INVOICE_ISSUED = 'invoice_issued';

    public const EVENT_BOOKING_REMINDER = 'booking_reminder';

    public const EVENT_SERVICE_REMINDER = 'service_reminder';

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createNotification(array $data): WorkshopNotification
    {
        $tenantId = (int) ($data['tenant_id'] ?? $this->tenantContext->tenantId());
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : $this->tenantContext->branchId();
        $customerId = isset($data['customer_id']) ? (int) $data['customer_id'] : null;

        $recipientUserId = $data['recipient_user_id'] ?? null;
        if ($recipientUserId === null && $customerId !== null) {
            $recipientUserId = User::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $customerId)
                ->value('id');
        }

        $contact = isset($data['recipient_contact']) ? trim((string) $data['recipient_contact']) : null;
        $message = trim((string) $data['message']);
        $whatsappUrl = $this->buildWhatsappUrl($contact, $message);

        $actor = $this->tenantContext->user();

        $waSettings = \Illuminate\Support\Facades\Schema::hasTable('tenant_whatsapp_settings')
            ? \App\Models\TenantWhatsAppSetting::withoutGlobalScopes()->where('tenant_id', $tenantId)->first()
            : null;
        $autoWaEnabled = $waSettings && $waSettings->is_enabled && $contact;

        $resolvedChannel = (string) ($data['channel'] ?? ($autoWaEnabled ? 'whatsapp_auto' : ($whatsappUrl ? 'whatsapp_manual' : 'in_app')));
        $initialStatus = $resolvedChannel === 'whatsapp_auto' ? 'queued' : 'sent';

        $notification = WorkshopNotification::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'recipient_user_id' => $recipientUserId,
            'customer_id' => $customerId,
            'work_order_id' => $data['work_order_id'] ?? null,
            'event_type' => (string) $data['event_type'],
            'channel' => $resolvedChannel,
            'title' => (string) $data['title'],
            'message' => $message,
            'recipient_name' => $data['recipient_name'] ?? null,
            'recipient_contact' => $contact,
            'whatsapp_url' => $whatsappUrl,
            'status' => $initialStatus,
            'sent_by' => $actor?->id,
            'sent_at' => $initialStatus === 'sent' ? now() : null,
        ]);

        if ($resolvedChannel === 'whatsapp_auto' && $contact) {
            try {
                app(WhatsAppIntegrationService::class)->enqueueOutboundMessage([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'customer_id' => $customerId,
                    'notification_id' => $notification->id,
                    'event_type' => $notification->event_type,
                    'recipient_phone' => $contact,
                    'rendered_body' => $message,
                    'idempotency_key' => $data['idempotency_key'] ?? ('NOTIF-WA-'.$notification->uuid),
                ]);
            } catch (\Illuminate\Validation\ValidationException) {
                $notification->update(['status' => 'skipped_opt_out']);
            }
        }

        if ($this->tenantContext->hasTenant()) {
            $this->auditLogger->log(
                action: 'notification.created',
                module: 'notifications',
                entity: $notification,
                newValues: [
                    'event_type' => $notification->event_type,
                    'channel' => $notification->channel,
                    'recipient_name' => $notification->recipient_name,
                ],
                branchId: $branchId,
            );
        }

        return $notification;
    }

    public function notifyBookingConfirmed(Booking $booking): WorkshopNotification
    {
        $booking->loadMissing(['customer', 'vehicle', 'branch', 'tenant']);
        $workshopName = $booking->tenant?->name ?? 'Bengkel Kami';
        $plate = $booking->vehicle?->plate_number ?? '-';
        $dateStr = $booking->booking_date?->format('d/m/Y') ?? '-';

        $msg = "Halo {$booking->customer?->name}, booking servis Anda *{$booking->booking_number}* untuk kendaraan *{$plate}* di *{$workshopName} ({$booking->branch?->name})* pada tanggal *{$dateStr} pukul {$booking->booking_time}* telah DIKONFIRMASI. Terima kasih.";

        return $this->createNotification([
            'tenant_id' => $booking->tenant_id,
            'branch_id' => $booking->branch_id,
            'customer_id' => $booking->customer_id,
            'event_type' => self::EVENT_BOOKING_CONFIRMED,
            'channel' => 'whatsapp_manual',
            'title' => "Booking {$booking->booking_number} Dikonfirmasi",
            'message' => $msg,
            'recipient_name' => $booking->customer?->name,
            'recipient_contact' => $booking->customer?->phone,
        ]);
    }

    public function notifyDpVerified(BookingPayment $payment): WorkshopNotification
    {
        $payment->loadMissing(['booking.customer', 'booking.vehicle', 'booking.branch']);
        $booking = $payment->booking;
        $amountStr = Format::rupiah($payment->amount);

        $msg = "Halo {$booking?->customer?->name}, pembayaran Uang Muka (DP) *{$payment->payment_number}* sebesar *{$amountStr}* untuk booking *{$booking?->booking_number}* ({$booking?->vehicle?->plate_number}) telah DIVERIFIKASI. Dana DP otomatis menjadi pengurang tagihan akhir Anda.";

        return $this->createNotification([
            'tenant_id' => $payment->tenant_id,
            'branch_id' => $payment->branch_id,
            'customer_id' => $booking?->customer_id,
            'event_type' => self::EVENT_DP_VERIFIED,
            'channel' => 'whatsapp_manual',
            'title' => "DP Booking {$payment->payment_number} Terverifikasi",
            'message' => $msg,
            'recipient_name' => $booking?->customer?->name,
            'recipient_contact' => $booking?->customer?->phone,
        ]);
    }

    public function notifyEstimateSent(EstimateVersion $version, ?string $approvalUrl = null, ?string $plainOtp = null, bool $isAdditionalWork = false): WorkshopNotification
    {
        $estimate = Estimate::withoutGlobalScopes()->with(['customer', 'fleetCompany', 'vehicle', 'branch', 'workOrder'])->findOrFail($version->estimate_id);
        $tenant = Tenant::withoutGlobalScopes()->find($estimate->tenant_id);
        $recipientName = $estimate->fleetCompany?->pic_name ?: ($estimate->fleetCompany?->name ?? $estimate->customer?->name ?? 'Pelanggan');
        $contact = $estimate->fleetCompany?->phone ?: $estimate->customer?->phone;
        $totalStr = Format::rupiah($version->grand_total);

        $headline = $isAdditionalWork
            ? "Permohonan persetujuan pekerjaan tambahan ({$version->version_code})"
            : "Rincian estimasi biaya servis ({$version->version_code})";

        $msg = "Halo {$recipientName}, {$headline} dari *".($tenant?->name ?? 'Bengkel')." ({$estimate->branch?->name})* untuk kendaraan *{$estimate->vehicle?->plate_number}* (WO: *{$estimate->workOrder?->wo_number}*) senilai *{$totalStr}* menunggu persetujuan Anda.";
        if ($approvalUrl) {
            $msg .= "\n\nTautan Persetujuan Resmi: {$approvalUrl}";
        }
        if ($plainOtp) {
            $msg .= "\nKode OTP Verifikasi: *{$plainOtp}*";
        }

        return $this->createNotification([
            'tenant_id' => $estimate->tenant_id,
            'branch_id' => $estimate->branch_id,
            'customer_id' => $estimate->customer_id,
            'work_order_id' => $estimate->work_order_id,
            'event_type' => $isAdditionalWork ? self::EVENT_ADDITIONAL_WORK : self::EVENT_ESTIMATE_SENT,
            'channel' => 'whatsapp_manual',
            'title' => ($isAdditionalWork ? 'Pekerjaan Tambahan ' : 'Estimasi ')."{$estimate->estimate_number} ({$version->version_code})",
            'message' => $msg,
            'recipient_name' => $recipientName,
            'recipient_contact' => $contact,
        ]);
    }

    public function notifyReadyForPickup(WorkOrder $workOrder): WorkshopNotification
    {
        $workOrder->loadMissing(['customer', 'fleetCompany', 'vehicle', 'branch']);
        $tenant = Tenant::withoutGlobalScopes()->find($workOrder->tenant_id);
        $recipientName = $workOrder->fleetCompany?->pic_name ?: ($workOrder->customer?->name ?? 'Pelanggan');
        $contact = $workOrder->fleetCompany?->phone ?: $workOrder->customer?->phone;

        $msg = "Halo {$recipientName}, kendaraan *{$workOrder->vehicle?->plate_number}* dengan Work Order *{$workOrder->wo_number}* di *".($tenant?->name ?? 'Bengkel')." ({$workOrder->branch?->name})* telah dinyatakan *LULUS Quality Control (QC)* dan *SIAP DIAMBIL*. Silakan menuju kasir cabang untuk proses penyelesaian & serah terima.";

        return $this->createNotification([
            'tenant_id' => $workOrder->tenant_id,
            'branch_id' => $workOrder->branch_id,
            'customer_id' => $workOrder->customer_id,
            'work_order_id' => $workOrder->id,
            'event_type' => self::EVENT_READY_FOR_PICKUP,
            'channel' => 'whatsapp_manual',
            'title' => "Kendaraan {$workOrder->vehicle?->plate_number} Siap Diambil",
            'message' => $msg,
            'recipient_name' => $recipientName,
            'recipient_contact' => $contact,
        ]);
    }

    public function notifyInvoiceIssued(Invoice $invoice): WorkshopNotification
    {
        $invoice->loadMissing(['customer', 'fleetCompany', 'vehicle', 'branch', 'workOrder']);
        $tenant = Tenant::withoutGlobalScopes()->find($invoice->tenant_id);
        $recipientName = $invoice->fleetCompany?->pic_name ?: ($invoice->customer?->name ?? 'Pelanggan');
        $contact = $invoice->fleetCompany?->phone ?: $invoice->customer?->phone;

        $grandStr = Format::rupiah($invoice->grand_total);
        $dpStr = Format::rupiah($invoice->dp_allocated_amount);
        $balanceStr = Format::rupiah($invoice->balance_due);

        $msg = "Halo {$recipientName}, Invoice resmi *{$invoice->invoice_number}* untuk kendaraan *{$invoice->vehicle?->plate_number}* di *".($tenant?->name ?? 'Bengkel')." ({$invoice->branch?->name})* telah diterbitkan.\nTotal Tagihan: *{$grandStr}*\nPotongan DP: *{$dpStr}*\nSisa Pembayaran: *{$balanceStr}*";

        return $this->createNotification([
            'tenant_id' => $invoice->tenant_id,
            'branch_id' => $invoice->branch_id,
            'customer_id' => $invoice->customer_id,
            'work_order_id' => $invoice->work_order_id,
            'event_type' => self::EVENT_INVOICE_ISSUED,
            'channel' => 'whatsapp_manual',
            'title' => "Invoice {$invoice->invoice_number} Diterbitkan",
            'message' => $msg,
            'recipient_name' => $recipientName,
            'recipient_contact' => $contact,
        ]);
    }

    public function markAsRead(WorkshopNotification $notification, User $actor): WorkshopNotification
    {
        if ((int) $notification->tenant_id !== (int) $actor->tenant_id) {
            throw new AuthorizationException('Akses notifikasi lintas-tenant ditolak.');
        }

        if ($actor->isCustomer() && (int) $notification->customer_id !== (int) $actor->customer_id && (int) $notification->recipient_user_id !== (int) $actor->id) {
            throw new AuthorizationException('Anda hanya dapat menandai notifikasi milik Anda sendiri.');
        }

        $notification->update([
            'status' => 'read',
            'read_at' => $notification->read_at ?? now(),
        ]);

        return $notification->fresh();
    }

    public function buildWhatsappUrl(?string $phone, string $message): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 8) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
