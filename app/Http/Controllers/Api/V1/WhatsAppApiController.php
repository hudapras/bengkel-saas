<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\WhatsAppOutboundMessage;
use App\Models\WhatsAppTemplate;
use App\Services\Notification\WhatsAppIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class WhatsAppApiController extends ApiController
{
    public function __construct(
        private readonly WhatsAppIntegrationService $whatsAppService,
    ) {}

    public function settings(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('notifications.view'), 403);

        $settings = $this->whatsAppService->getOrCreateSettings($user->tenant_id);
        $templates = WhatsAppTemplate::query()->orderBy('event_type')->get();

        return $this->success([
            'settings' => $settings,
            'credentials_configured' => [
                'has_api_token' => ! empty($settings->getRawOriginal('api_token')),
                'has_webhook_secret' => ! empty($settings->getRawOriginal('webhook_secret')),
            ],
            'templates' => $templates,
            'supported_events' => WhatsAppIntegrationService::SUPPORTED_EVENTS,
        ], 'Konfigurasi adapter WhatsApp Business API berhasil dimuat.');
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['nullable', Rule::in(['sandbox', 'whatsapp_cloud'])],
            'is_enabled' => ['nullable', 'boolean'],
            'is_production_approved' => ['nullable', 'boolean'],
            'sender_phone_number' => ['nullable', 'string', 'max:40'],
            'api_endpoint' => ['nullable', 'url', 'max:255'],
            'api_token' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'default_max_attempts' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        $updated = $this->whatsAppService->updateSettings($request->user(), $validated);

        return $this->success($updated, 'Pengaturan WhatsApp Business API berhasil diperbarui.');
    }

    public function upsertTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'template_code' => ['required', 'string', 'max:80'],
            'event_type' => ['required', Rule::in(array_keys(WhatsAppIntegrationService::SUPPORTED_EVENTS))],
            'language_code' => ['nullable', 'string', 'max:10'],
            'body_template' => ['required', 'string', 'max:2000'],
            'approval_status' => ['nullable', Rule::in(['approved', 'pending', 'rejected', 'unavailable'])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tpl = $this->whatsAppService->upsertTemplate($request->user(), $validated);

        return $this->success($tpl, 'Template pesan WhatsApp berhasil disimpan.', 201);
    }

    public function outboundIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('notifications.view'), 403);

        $query = WhatsAppOutboundMessage::query()->with('customer');
        if ($status = $request->query('status')) {
            $query->where('status', (string) $status);
        }

        $items = $query->latest('id')->paginate((int) $request->query('per_page', 20));

        return $this->paginated(JsonResource::collection($items), $items, 'Daftar antrean pengiriman WhatsApp berhasil dimuat.');
    }

    public function enqueue(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('notifications.manage'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'event_type' => ['required', Rule::in(array_keys(WhatsAppIntegrationService::SUPPORTED_EVENTS))],
            'template_code' => ['nullable', 'string', 'max:80'],
            'recipient_phone' => ['required', 'string', 'max:40'],
            'rendered_body' => ['required', 'string', 'max:3000'],
            'idempotency_key' => ['required', 'string', 'max:140'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:5'],
            'simulate_provider_failure' => ['nullable', 'boolean'],
            'dispatch_now' => ['nullable', 'boolean'],
        ]);

        $dispatchToQueue = (bool) ($validated['dispatch_now'] ?? true);
        $msg = $this->whatsAppService->enqueueOutboundMessage($validated, $dispatchToQueue);

        return $this->success($msg, 'Pesan WhatsApp berhasil dimasukkan ke antrean (status: queued).', 201);
    }

    public function retry(Request $request, WhatsAppOutboundMessage $message): JsonResponse
    {
        $retried = $this->whatsAppService->retryFailedMessage($request->user(), $message);

        return $this->success($retried, 'Percobaan ulang pengiriman WhatsApp telah dijalankan.');
    }

    public function handleWebhook(Request $request, string $provider): JsonResponse
    {
        $headers = [
            'X-WhatsApp-Signature' => $request->header('X-WhatsApp-Signature', ''),
            'X-Hub-Signature-256' => $request->header('X-Hub-Signature-256', ''),
            'X-Webhook-Timestamp' => $request->header('X-Webhook-Timestamp', ''),
            'User-Agent' => $request->userAgent(),
        ];

        $result = $this->whatsAppService->handleWebhook($provider, $request->getContent(), $headers);

        return $this->success($result, 'Webhook WhatsApp berhasil diproses.');
    }
}
