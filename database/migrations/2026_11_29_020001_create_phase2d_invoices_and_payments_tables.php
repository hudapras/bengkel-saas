<?php

use App\Models\Permission;
use App\Models\Tenant;
use App\Support\RbacCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->restrictOnDelete();
            $table->foreignId('replaces_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->string('invoice_number', 50);
            $table->string('status', 30)->default('issued'); // draft | issued | partially_paid | paid | credit_approved | voided
            $table->string('payment_term_type', 20)->default('cash'); // cash | credit_tempo
            $table->date('due_date')->nullable();
            $table->decimal('subtotal_services', 15, 2)->default(0);
            $table->decimal('subtotal_parts', 15, 2)->default(0);
            $table->decimal('additional_fees', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('dp_allocated_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('overpayment_amount', 15, 2)->default(0);
            $table->decimal('balance_due', 15, 2)->default(0);
            $table->foreignId('credit_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('credit_approved_at')->nullable();
            $table->text('credit_approval_notes')->nullable();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'invoice_number'], 'uk_invoices_tenant_number');
            $table->index(['tenant_id', 'branch_id', 'status', 'issued_at'], 'idx_invoices_reporting');
            $table->index(['tenant_id', 'work_order_id', 'status'], 'idx_invoices_wo_status');
        });

        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('work_order_item_id')->nullable()->constrained('work_order_items')->nullOnDelete();
            $table->string('item_type', 20); // service | sparepart | additional_fee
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
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('booking_payment_id')->constrained('booking_payments')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('status', 20)->default('active'); // active | reversed
            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('allocated_at');
            $table->timestamp('reversed_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'invoice_id', 'status'], 'idx_pay_alloc_invoice');
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('payment_number', 50);
            $table->string('payment_method', 30); // cash | manual_transfer | qris | edc_card
            $table->string('payment_reference', 120)->nullable();
            $table->string('idempotency_key', 100);
            $table->decimal('amount', 15, 2);
            $table->decimal('applied_amount', 15, 2)->default(0);
            $table->decimal('overpayment_amount', 15, 2)->default(0);
            $table->decimal('refunded_amount', 15, 2)->default(0);
            $table->string('status', 30)->default('success'); // waiting_verification | success | failed | partially_refunded | refunded
            $table->foreignId('proof_tenant_file_id')->nullable()->constrained('tenant_files')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'payment_number'], 'uk_payments_tenant_number');
            $table->unique(['tenant_id', 'idempotency_key'], 'uk_payments_tenant_idemp');
            $table->index(['tenant_id', 'branch_id', 'status', 'paid_at'], 'idx_payments_period');
        });

        Schema::create('payment_refunds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('refund_number', 50);
            $table->decimal('amount', 15, 2);
            $table->string('refund_method', 30)->default('cash');
            $table->string('status', 20)->default('completed');
            $table->text('reason');
            $table->foreignId('processed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'refund_number'], 'uk_payment_refunds_tenant_num');
        });

        if (Schema::hasTable('permissions') && Permission::query()->exists()) {
            RbacCatalog::syncPermissionsAndPlatformRole();
            Tenant::withoutGlobalScopes()->each(function (Tenant $tenant): void {
                RbacCatalog::provisionTenantRoles($tenant, true);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
