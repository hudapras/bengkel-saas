<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_warranty_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('default_duration_days')->default(30);
            $table->unsignedInteger('default_km_limit')->nullable();
            $table->text('coverage_terms')->nullable();
            $table->text('exclusions_notes')->nullable();
            $table->boolean('auto_issue_on_wo_complete')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('service_warranties', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->unique()->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->string('warranty_number', 60);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('start_odometer')->nullable();
            $table->unsignedInteger('max_odometer')->nullable();
            $table->json('covered_items_snapshot');
            $table->text('terms_notes')->nullable();
            $table->text('exclusions_notes')->nullable();
            $table->string('status', 30)->default('active');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'warranty_number'], 'service_warranties_tenant_number_unique');
            $table->index(['tenant_id', 'vehicle_id', 'status'], 'service_warranties_vehicle_status_idx');
        });

        Schema::create('warranty_claims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('service_warranty_id')->constrained('service_warranties')->cascadeOnDelete();
            $table->foreignId('origin_work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('rework_work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('claim_number', 60);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('customer_complaint');
            $table->unsignedInteger('claimed_odometer')->nullable();
            $table->text('inspection_notes')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('inspected_at')->nullable();
            $table->string('status', 30)->default('submitted');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->decimal('internal_rework_cost', 15, 2)->default(0);
            $table->text('resolution_notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'claim_number'], 'warranty_claims_tenant_number_unique');
            $table->index(['tenant_id', 'status'], 'warranty_claims_tenant_status_idx');
        });

        Schema::table('work_orders', function (Blueprint $table): void {
            $table->boolean('is_warranty_rework')->default(false)->after('invoice_settled_or_credit_approved');
            $table->foreignId('origin_work_order_id')->nullable()->after('is_warranty_rework')->constrained('work_orders')->nullOnDelete();
            $table->foreignId('warranty_claim_id')->nullable()->after('origin_work_order_id')->constrained('warranty_claims')->nullOnDelete();
            $table->decimal('internal_rework_cost', 15, 2)->default(0)->after('warranty_claim_id');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('warranty_claim_id');
            $table->dropConstrainedForeignId('origin_work_order_id');
            $table->dropColumn(['is_warranty_rework', 'internal_rework_cost']);
        });

        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('service_warranties');
        Schema::dropIfExists('tenant_warranty_settings');
    }
};
