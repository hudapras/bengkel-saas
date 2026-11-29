<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Persetujuan komunikasi & preferensi kanal pelanggan (dipakai bersama oleh Service Reminder 4B & WhatsApp 4E)
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'communication_opt_in')) {
                $table->boolean('communication_opt_in')->default(true)->after('pdp_consent_at');
            }
            if (! Schema::hasColumn('customers', 'preferred_notification_channel')) {
                $table->string('preferred_notification_channel', 25)->default('whatsapp')->after('communication_opt_in');
            }
            if (! Schema::hasColumn('customers', 'communication_consent_recorded_at')) {
                $table->timestamp('communication_consent_recorded_at')->nullable()->after('preferred_notification_channel');
            }
            if (! Schema::hasColumn('customers', 'communication_opted_out_at')) {
                $table->timestamp('communication_opted_out_at')->nullable()->after('communication_consent_recorded_at');
            }
        });

        Schema::create('service_reminders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('source_work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->foreignId('completed_work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->string('reminder_number', 50);
            $table->string('idempotency_key', 120);
            $table->date('scheduled_date');
            $table->unsignedBigInteger('base_odometer')->nullable();
            $table->unsignedBigInteger('target_odometer')->nullable();
            $table->unsignedSmallInteger('interval_months_snapshot')->default(6);
            $table->unsignedInteger('interval_km_snapshot')->nullable();
            $table->string('status', 20)->default('scheduled'); // scheduled | due | sent | completed | cancelled | failed
            $table->string('preferred_channel', 25)->default('whatsapp');
            $table->foreignId('notification_id')->nullable()->constrained('notifications')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reminder_number'], 'uk_service_reminders_tenant_num');
            $table->unique(['tenant_id', 'idempotency_key'], 'uk_service_reminders_tenant_idem');
            $table->index(['tenant_id', 'status', 'scheduled_date'], 'idx_service_reminders_due_scan');
            $table->index(['tenant_id', 'vehicle_id', 'status'], 'idx_service_reminders_vehicle');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_reminders');

        Schema::table('customers', function (Blueprint $table): void {
            foreach (['communication_opted_out_at', 'communication_consent_recorded_at', 'preferred_notification_channel', 'communication_opt_in'] as $col) {
                if (Schema::hasColumn('customers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
