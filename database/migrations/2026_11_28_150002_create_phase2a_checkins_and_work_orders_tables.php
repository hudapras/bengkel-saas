<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_checkins', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('checkin_number', 50);
            $table->foreignId('booking_id')->nullable()->unique('uk_checkins_booking_once')->constrained('bookings')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('checked_in_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('checked_in_at');
            $table->unsignedBigInteger('odometer_value')->default(0);
            $table->string('odometer_unit', 10)->default('km');
            $table->string('fuel_level', 30)->nullable();
            $table->text('customer_complaint');
            $table->text('vehicle_condition')->nullable();
            $table->text('advisor_notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'checkin_number'], 'uk_checkins_tenant_number');
            $table->index(['tenant_id', 'branch_id', 'checked_in_at'], 'idx_checkins_branch_date');
        });

        Schema::create('checkin_inspections', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('vehicle_checkin_id')->constrained('vehicle_checkins')->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->constrained('vehicle_types')->restrictOnDelete();
            $table->json('checklist_template_snapshot')->nullable();
            $table->foreignId('inspector_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('inspected_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('checkin_inspection_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('checkin_inspection_id')->constrained('checkin_inspections')->cascadeOnDelete();
            $table->string('item_name', 200);
            $table->string('result_status', 30)->default('good'); // good | attention | damaged | not_applicable
            $table->text('notes')->nullable();
            $table->foreignId('photo_tenant_file_id')->nullable()->constrained('tenant_files')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checkin_photos', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('vehicle_checkin_id')->constrained('vehicle_checkins')->cascadeOnDelete();
            $table->string('photo_type', 50); // front | rear | right | left | interior | dashboard | special_condition
            $table->foreignId('tenant_file_id')->constrained('tenant_files')->cascadeOnDelete();
            $table->string('caption')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('odometer_readings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('vehicle_checkin_id')->nullable()->constrained('vehicle_checkins')->nullOnDelete();
            $table->unsignedBigInteger('odometer_value');
            $table->unsignedBigInteger('previous_value')->nullable();
            $table->string('unit', 10)->default('km');
            $table->string('source', 30)->default('checkin'); // checkin | work_order | manual | external
            $table->timestamp('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verification_status', 30)->default('verified'); // verified | needs_verification | verified_override
            $table->string('notes')->nullable();
            $table->string('sync_status', 30)->default('not_applicable'); // not_applicable | pending | synced | failed
            $table->foreignId('integration_event_id')->nullable()->constrained('integration_events')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'vehicle_id', 'recorded_at'], 'idx_odometer_vehicle_history');
        });

        Schema::create('work_orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('wo_number', 50);
            $table->foreignId('booking_id')->nullable()->unique('uk_wo_booking_once')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('vehicle_checkin_id')->nullable()->unique('uk_wo_checkin_once')->constrained('vehicle_checkins')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_advisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('odometer')->default(0);
            $table->unsignedBigInteger('odometer_out')->nullable();
            $table->text('complaint');
            $table->text('advisor_notes')->nullable();
            $table->string('status', 30)->default('checked_in');
            $table->timestamp('entered_at');
            $table->timestamp('target_completion_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('handover_at')->nullable();
            $table->foreignId('handed_over_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->boolean('has_approved_estimate')->default(false);
            $table->boolean('qc_passed')->default(false);
            $table->boolean('invoice_settled_or_credit_approved')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'wo_number'], 'uk_wo_tenant_number');
            $table->index(['tenant_id', 'branch_id', 'status', 'entered_at'], 'idx_wo_branch_status_entered');
            $table->index(['tenant_id', 'customer_id'], 'idx_wo_customer');
            $table->index(['tenant_id', 'vehicle_id'], 'idx_wo_vehicle');
        });

        Schema::create('work_order_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('item_type', 20); // service | sparepart
            $table->unsignedBigInteger('source_item_id')->nullable();
            $table->string('item_code_snapshot', 60)->nullable();
            $table->string('item_name', 180);
            $table->text('description')->nullable();
            $table->decimal('qty', 12, 2)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('unit_cost_snapshot', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->foreignId('mechanic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('work_status', 30)->default('pending'); // pending | assigned | in_progress | waiting_part | completed | rework | cancelled
            $table->boolean('is_approved')->default(false);
            $table->boolean('is_additional')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'work_order_id'], 'idx_wo_items_wo');
        });

        Schema::create('work_order_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at')->useCurrent();
            $table->text('notes')->nullable();
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();

            $table->index(['tenant_id', 'work_order_id', 'id'], 'idx_wo_status_hist_lookup');
        });

        Schema::create('work_order_attachments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('tenant_file_id')->constrained('tenant_files')->cascadeOnDelete();
            $table->string('category', 50)->default('general');
            $table->string('caption')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_attachments');
        Schema::dropIfExists('work_order_status_histories');
        Schema::dropIfExists('work_order_items');
        Schema::dropIfExists('work_orders');
        Schema::dropIfExists('odometer_readings');
        Schema::dropIfExists('checkin_photos');
        Schema::dropIfExists('checkin_inspection_items');
        Schema::dropIfExists('checkin_inspections');
        Schema::dropIfExists('vehicle_checkins');
    }
};
