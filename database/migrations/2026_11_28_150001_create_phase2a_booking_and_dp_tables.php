<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->default(0);
            $table->string('doc_type', 20);
            $table->string('period', 10);
            $table->unsignedInteger('last_sequence')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'doc_type', 'period'], 'uk_doc_seq_atomic');
        });

        Schema::create('tenant_dp_settings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('dp_mode', 20)->default('none'); // none | optional | mandatory
            $table->string('calculation_type', 20)->default('fixed'); // fixed | percentage
            $table->decimal('fixed_amount', 15, 2)->default(0);
            $table->decimal('percentage_value', 5, 2)->default(0);
            $table->unsignedInteger('payment_deadline_minutes')->default(120);
            $table->unsignedSmallInteger('refundable_before_hours')->default(24);
            $table->text('refund_policy_notes')->nullable();
            $table->json('bank_accounts')->nullable();
            $table->json('checkin_photo_categories')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('booking_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->date('slot_date');
            $table->time('slot_time');
            $table->unsignedSmallInteger('capacity')->default(4);
            $table->unsignedSmallInteger('booked_count')->default(0);
            $table->boolean('is_blocked')->default(false);
            $table->timestamps();

            $table->unique(['branch_id', 'slot_date', 'slot_time'], 'uk_booking_slots_branch_datetime');
            $table->index(['tenant_id', 'branch_id', 'slot_date'], 'idx_booking_slots_lookup');
        });

        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('booking_number', 50);
            $table->string('booking_source', 30)->default('service_advisor'); // service_advisor | customer_portal | walk_in
            $table->boolean('is_walk_in')->default(false);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('booking_slot_id')->nullable()->constrained('booking_slots')->nullOnDelete();
            $table->date('booking_date');
            $table->time('booking_time');
            $table->unsignedSmallInteger('estimated_duration_minutes')->default(60);
            $table->decimal('estimated_total', 15, 2)->default(0);
            $table->text('complaint');
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('waiting_confirmation');
            $table->string('dp_mode_snapshot', 20)->default('none');
            $table->decimal('dp_required_amount', 15, 2)->default(0);
            $table->decimal('dp_paid_amount', 15, 2)->default(0);
            $table->string('dp_status', 30)->default('not_required');
            $table->timestamp('dp_hold_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'booking_number'], 'uk_bookings_tenant_number');
            $table->index(['tenant_id', 'branch_id', 'booking_date', 'status'], 'idx_bookings_branch_schedule');
            $table->index(['tenant_id', 'customer_id'], 'idx_bookings_customer');
            $table->index(['tenant_id', 'vehicle_id'], 'idx_bookings_vehicle');
        });

        Schema::create('booking_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('vehicle_service_id')->nullable()->constrained('vehicle_services')->nullOnDelete();
            $table->string('service_code_snapshot', 40)->nullable();
            $table->string('service_name', 180);
            $table->unsignedSmallInteger('estimated_duration_minutes')->default(60);
            $table->decimal('unit_price_snapshot', 15, 2)->default(0);
            $table->decimal('qty', 12, 2)->default(1);
            $table->decimal('subtotal_snapshot', 15, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'booking_id'], 'idx_booking_services_booking');
        });

        Schema::create('booking_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'booking_id'], 'idx_booking_histories_lookup');
        });

        Schema::create('booking_payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->string('payment_number', 50);
            $table->string('payment_method', 30); // cash | manual_transfer | payment_gateway
            $table->string('gateway_provider', 40)->nullable();
            $table->string('provider_transaction_id', 100)->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->decimal('amount', 15, 2);
            $table->decimal('allocated_amount', 15, 2)->default(0);
            $table->decimal('overpayment_amount', 15, 2)->default(0);
            $table->string('status', 30)->default('pending');
            $table->string('bank_destination', 150)->nullable();
            $table->string('sender_bank_name', 100)->nullable();
            $table->string('sender_account_name', 150)->nullable();
            $table->foreignId('proof_tenant_file_id')->nullable()->constrained('tenant_files')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_notes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('gateway_payload')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'payment_number'], 'uk_booking_payments_number');
            $table->index(['tenant_id', 'branch_id', 'status'], 'idx_booking_payments_status');
            $table->index(['tenant_id', 'booking_id'], 'idx_booking_payments_booking');
        });

        Schema::create('booking_payment_refunds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('booking_payment_id')->constrained('booking_payments')->restrictOnDelete();
            $table->string('refund_number', 50);
            $table->decimal('amount', 15, 2);
            $table->string('refund_method', 30); // cash | manual_transfer | payment_gateway
            $table->string('status', 30)->default('completed');
            $table->string('provider_refund_id', 100)->nullable();
            $table->text('reason');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'refund_number'], 'uk_booking_refunds_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_payment_refunds');
        Schema::dropIfExists('booking_payments');
        Schema::dropIfExists('booking_status_histories');
        Schema::dropIfExists('booking_services');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_slots');
        Schema::dropIfExists('tenant_dp_settings');
        Schema::dropIfExists('document_sequences');
    }
};
