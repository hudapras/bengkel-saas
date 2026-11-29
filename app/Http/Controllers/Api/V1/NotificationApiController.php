<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\WorkshopNotification;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class NotificationApiController extends ApiController
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('notifications.view'), 403);

        $query = WorkshopNotification::query()->with(['workOrder', 'customer', 'branch']);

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

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        $items = $query->latest('id')->paginate((int) $request->query('per_page', 20));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar notifikasi berhasil dimuat.');
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('notifications.manage'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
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
            'channel' => ['nullable', Rule::in(['in_app', 'email', 'whatsapp_manual'])],
            'title' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:3000'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_contact' => ['nullable', 'string', 'max:120'],
        ]);

        $notif = $this->notificationService->createNotification($validated);

        return $this->success($notif, 'Notifikasi dan tautan pesan WhatsApp berhasil dibuat.', 201);
    }

    public function markRead(Request $request, WorkshopNotification $notification): JsonResponse
    {
        $updated = $this->notificationService->markAsRead($notification, $request->user());

        return $this->success($updated, 'Notifikasi ditandai sudah dibaca.');
    }
}
