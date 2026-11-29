<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_whatsapp_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('provider', 40)->default('sandbox');
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_production_approved')->default(false);
            $table->string('sender_phone_number', 40)->nullable();
            $table->string('api_endpoint', 255)->nullable();
            $table->text('api_token')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->unsignedTinyInteger('default_max_attempts')->default(3);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('whatsapp_templates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('template_code', 80);
            $table->string('event_type', 60);
            $table->string('language_code', 10)->default('id');
            $table->text('body_template');
            $table->string('approval_status', 30)->default('approved'); // approved | pending | rejected | unavailable
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'template_code'], 'whatsapp_templates_tenant_code_unique');
            $table->index(['tenant_id', 'event_type', 'is_active'], 'whatsapp_templates_event_idx');
        });

        Schema::create('whatsapp_outbound_messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('notification_id')->nullable()->constrained('notifications')->nullOnDelete();
            $table->string('event_type', 60);
            $table->string('template_code', 80)->nullable();
            $table->string('recipient_phone', 40);
            $table->string('idempotency_key', 140);
            $table->string('provider', 40)->default('sandbox');
            $table->string('provider_message_id', 120)->nullable()->index();
            $table->json('payload_snapshot');
            $table->string('status', 30)->default('queued'); // queued | sent | delivered | read | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->text('last_error')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key'], 'wa_outbound_tenant_idem_unique');
            $table->index(['tenant_id', 'status'], 'wa_outbound_tenant_status_idx');
        });

        Schema::create('whatsapp_webhook_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('webhook_event_id', 120)->nullable()->index();
            $table->string('provider_message_id', 120)->nullable()->index();
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_status', 40);
            $table->json('headers_snapshot')->nullable();
            $table->json('payload')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_webhook_logs');
        Schema::dropIfExists('whatsapp_outbound_messages');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('tenant_whatsapp_settings');
    }
};
