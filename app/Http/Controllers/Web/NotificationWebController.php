<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\WhatsAppOutboundMessage;
use App\Models\WorkOrder;
use App\Models\WorkshopNotification;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsAppIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NotificationWebController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly WhatsAppIntegrationService $whatsAppService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('notifications.view'), 403);

        $query = WorkshopNotification::query()->with(['workOrder.vehicle', 'customer', 'branch', 'sender']);

        if ($user->isCustomer()) {
            $query->where(function ($q) use ($user): void {
                $q->where('recipient_user_id', $user->id);
                if ($user->customer_id) {
                    $q->orWhere('customer_id', $user->customer_id);
                }
            });
        } elseif ($user->isFleetManager()) {
            $query->where(function ($q) use ($user): void {
                $q->where('recipient_user_id', $user->id)
                    ->orWhereHas('workOrder', fn ($wq) => $wq->where('fleet_company_id', $user->fleet_company_id ?? 0));
            });
        } elseif (! $user->isOwner()) {
            $branchIds = $user->branches()->pluck('branches.id')->all();
            $query->where(function ($q) use ($user, $branchIds): void {
                $q->where('recipient_user_id', $user->id)
                    ->orWhereNull('branch_id')
                    ->orWhereIn('branch_id', $branchIds);
            });
        }

        $notifications = $query->latest('id')->paginate(20)->withQueryString();
        $customers = $user->hasPermissionTo('notifications.manage')
            ? Customer::query()->orderBy('name')->limit(100)->get()
            : collect();
        $recentWorkOrders = $user->hasPermissionTo('notifications.manage')
            ? WorkOrder::query()->with(['customer', 'vehicle'])->latest('id')->limit(50)->get()
            : collect();

        $waSettings = $this->whatsAppService->getOrCreateSettings($user->tenant_id);
        $outboundQueue = WhatsAppOutboundMessage::query()->latest('id')->limit(15)->get();

        return view('notifications.index', compact('notifications', 'customers', 'recentWorkOrders', 'waSettings', 'outboundQueue'));
    }

    public function updateWhatsAppSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(['sandbox', 'whatsapp_cloud'])],
            'is_enabled' => ['nullable', 'boolean'],
            'sender_phone_number' => ['nullable', 'string', 'max:40'],
            'api_endpoint' => ['nullable', 'url', 'max:255'],
            'api_token' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'default_max_attempts' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        $validated['is_enabled'] = $request->boolean('is_enabled');
        $this->whatsAppService->updateSettings($request->user(), $validated);

        return back()->with('status', 'Pengaturan adapter WhatsApp Business API berhasil disimpan.');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo('notifications.manage'), 403);

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'work_order_id' => ['nullable', 'integer'],
            'event_type' => ['required', Rule::in([
                NotificationService::EVENT_BOOKING_CONFIRMED,
                NotificationService::EVENT_DP_VERIFIED,
                NotificationService::EVENT_ESTIMATE_SENT,
                NotificationService::EVENT_ADDITIONAL_WORK,
                NotificationService::EVENT_READY_FOR_PICKUP,
                NotificationService::EVENT_INVOICE_ISSUED,
            ])],
            'title' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:3000'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_contact' => ['nullable', 'string', 'max:120'],
        ]);

        $this->notificationService->createNotification($validated);

        return back()->with('status', 'Notifikasi & tautan pesan WhatsApp berhasil dibuat.');
    }

    public function markRead(Request $request, WorkshopNotification $notification): RedirectResponse
    {
        $this->notificationService->markAsRead($notification, $request->user());

        return back()->with('status', 'Notifikasi ditandai sudah dibaca.');
    }
}
