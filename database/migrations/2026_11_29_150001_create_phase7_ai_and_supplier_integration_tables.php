<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistant_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 60)->default('sandbox_rule_based');
            $table->boolean('is_advisory_only')->default(true);
            $table->json('sanitized_context_snapshot');
            $table->text('complaint_summary');
            $table->text('service_history_summary');
            $table->json('initial_inspection_suggestions');
            $table->json('data_sources_used');
            $table->boolean('incomplete_history_warning')->default(false);
            $table->string('feedback_status', 20)->default('pending'); // pending | accepted | rejected | corrected
            $table->foreignId('feedback_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('feedback_notes')->nullable();
            $table->timestamp('feedback_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'work_order_id'], 'ai_sugg_tenant_wo_idx');
        });

        Schema::create('supplier_sku_mappings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('sparepart_id')->constrained('spareparts')->cascadeOnDelete();
            $table->string('supplier_sku', 80);
            $table->string('supplier_unit', 30)->default('pcs');
            $table->decimal('conversion_factor', 10, 4)->default(1);
            $table->decimal('supplier_unit_price', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'supplier_id', 'sparepart_id'], 'sup_sku_map_unique');
        });

        Schema::create('supplier_order_syncs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('provider', 60)->default('sandbox_supplier_api');
            $table->string('idempotency_key', 120);
            $table->string('external_order_id', 120)->nullable()->index();
            $table->string('sync_status', 30)->default('queued'); // queued | synced | failed
            $table->string('local_po_status_snapshot', 40);
            $table->string('supplier_status', 40)->nullable();
            $table->string('reconciliation_status', 30)->default('pending'); // pending | matched | mismatch
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->json('request_payload');
            $table->json('response_payload')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key'], 'sup_order_sync_idem_unique');
            $table->index(['tenant_id', 'purchase_order_id'], 'sup_order_sync_po_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_order_syncs');
        Schema::dropIfExists('supplier_sku_mappings');
        Schema::dropIfExists('ai_assistant_suggestions');
    }
};
