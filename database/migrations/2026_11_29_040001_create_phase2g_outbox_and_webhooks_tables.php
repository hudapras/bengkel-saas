<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_dp_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('tenant_dp_settings', 'sandbox_gateway_enabled')) {
                $table->boolean('sandbox_gateway_enabled')->default(true)->after('dp_mode');
            }
            if (! Schema::hasColumn('tenant_dp_settings', 'webhook_secret')) {
                $table->string('webhook_secret', 120)->nullable()->after('bank_accounts');
            }
        });

        Schema::create('integration_outboxes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->cascadeOnDelete();
            $table->string('event_type', 60);
            $table->string('idempotency_key', 120);
            $table->string('external_vehicle_id', 120)->nullable();
            $table->json('payload');
            $table->json('response_payload')->nullable();
            $table->string('status', 25)->default('pending'); // pending | processing | synced | retrying | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(3);
            $table->text('last_error')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key'], 'uk_outbox_tenant_idemp');
            $table->index(['status', 'next_retry_at'], 'idx_outbox_retry_scan');
            $table->index(['tenant_id', 'status', 'created_at'], 'idx_outbox_tenant_status');
        });

        Schema::create('payment_webhook_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('webhook_event_id', 120)->nullable();
            $table->string('provider_transaction_id', 120)->nullable();
            $table->foreignId('booking_payment_id')->nullable()->constrained('booking_payments')->nullOnDelete();
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_status', 30); // processed | duplicate_ignored | rejected_signature | failed
            $table->json('headers_snapshot')->nullable();
            $table->json('payload')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'webhook_event_id'], 'idx_webhook_provider_event');
            $table->index(['tenant_id', 'processing_status', 'received_at'], 'idx_webhook_tenant_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_logs');
        Schema::dropIfExists('integration_outboxes');

        Schema::table('tenant_dp_settings', function (Blueprint $table): void {
            foreach (['webhook_secret', 'sandbox_gateway_enabled'] as $col) {
                if (Schema::hasColumn('tenant_dp_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
