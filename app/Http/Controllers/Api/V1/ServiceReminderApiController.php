<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Customer;
use App\Models\ServiceReminder;
use App\Models\Vehicle;
use App\Services\Reminder\ServiceReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class ServiceReminderApiController extends ApiController
{
    public function __construct(
        private readonly ServiceReminderService $reminderService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo('vehicles.view')
            || $user->hasPermissionTo('notifications.view')
            || $user->isCustomer()
            || $user->isFleetManager(),
            403
        );

        $query = ServiceReminder::query()->with(['vehicle', 'customer', 'branch', 'sourceWorkOrder']);

        if ($user->isCustomer()) {
            $query->where('customer_id', $user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->whereHas('vehicle', fn ($vq) => $vq->withoutGlobalScopes()->where('fleet_company_id', $user->fleet_company_id ?? 0));
        } elseif (! $user->isOwner()) {
            $allowed = $user->branches()->pluck('branches.id')->all();
            $query->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $allowed));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($vehicleId = $request->query('vehicle_id')) {
            $query->where('vehicle_id', (int) $vehicleId);
        }

        $items = $query->latest('id')->paginate((int) $request->query('per_page', 20));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar pengingat servis berhasil dimuat.');
    }

    public function storeForVehicle(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorize('update', $vehicle);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'scheduled_date' => ['required', 'date'],
            'target_odometer' => ['nullable', 'integer', 'min:0'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'preferred_channel' => ['nullable', Rule::in(['whatsapp', 'email', 'in_app'])],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reminder = $this->reminderService->createManualReminder($vehicle, $validated);

        return $this->success($reminder, 'Pengingat servis kendaraan berhasil dijadwalkan.', 201);
    }

    public function cancel(Request $request, ServiceReminder $reminder): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('vehicles.update') || $request->user()->hasPermissionTo('notifications.manage'), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->reminderService->cancelReminder($reminder, $validated['reason']);

        return $this->success($updated, 'Pengingat servis berhasil dibatalkan.');
    }

    public function complete(Request $request, ServiceReminder $reminder): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('vehicles.update') || $request->user()->hasPermissionTo('work_orders.update'), 403);

        $updated = $this->reminderService->completeReminder($reminder);

        return $this->success($updated, 'Pengingat servis ditandai selesai.');
    }

    public function processDue(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('notifications.manage'), 403);

        $stats = $this->reminderService->processDueReminders((int) $request->user()->tenant_id);

        return $this->success($stats, 'Pemeriksaan pengingat jatuh tempo berhasil dijalankan.');
    }

    public function updateCustomerConsent(Request $request, Customer $customer): JsonResponse
    {
        $user = $request->user();
        $isSelfCustomer = $user->isCustomer() && (int) $user->customer_id === (int) $customer->id;
        abort_unless($isSelfCustomer || $user->hasPermissionTo('customers.update'), 403);

        $validated = $request->validate([
            'communication_opt_in' => ['required', 'boolean'],
            'preferred_notification_channel' => ['nullable', Rule::in(['whatsapp', 'email', 'in_app'])],
        ]);

        $optIn = (bool) $validated['communication_opt_in'];
        $customer->update([
            'communication_opt_in' => $optIn,
            'preferred_notification_channel' => $validated['preferred_notification_channel'] ?? $customer->preferred_notification_channel,
            'communication_consent_recorded_at' => $optIn ? now() : $customer->communication_consent_recorded_at,
            'communication_opted_out_at' => $optIn ? null : now(),
        ]);

        return $this->success($customer->fresh(), 'Preferensi komunikasi pelanggan berhasil diperbarui.');
    }
}
