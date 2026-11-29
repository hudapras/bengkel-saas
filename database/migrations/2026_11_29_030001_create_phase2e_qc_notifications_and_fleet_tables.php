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
        Schema::table('fleet_companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('fleet_companies', 'pic_name')) {
                $table->string('pic_name', 120)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('fleet_companies', 'credit_limit')) {
                $table->decimal('credit_limit', 15, 2)->nullable()->after('approval_limit_amount');
            }
            if (! Schema::hasColumn('fleet_companies', 'payment_term_days')) {
                $table->unsignedSmallInteger('payment_term_days')->default(30)->after('credit_limit');
            }
        });

        Schema::create('fleet_users', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fleet_company_id')->constrained('fleet_companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('fleet_role', 30)->default('pic_approver'); // pic_approver | viewer | driver
            $table->boolean('can_approve_estimate')->default(true);
            $table->decimal('approval_limit', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['fleet_company_id', 'user_id'], 'uk_fleet_users_company_user');
            $table->index(['tenant_id', 'fleet_company_id', 'is_active'], 'idx_fleet_users_active');
        });

        Schema::create('quality_controls', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('qc_number', 50);
            $table->foreignId('inspector_id')->constrained('users')->restrictOnDelete();
            $table->string('result', 20); // passed | failed_rework
            $table->boolean('road_test_done')->default(false);
            $table->unsignedBigInteger('odometer_out')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('inspected_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'qc_number'], 'uk_quality_controls_tenant_num');
            $table->index(['tenant_id', 'work_order_id', 'inspected_at'], 'idx_qc_work_order');
            $table->index(['tenant_id', 'branch_id', 'result', 'inspected_at'], 'idx_qc_reporting');
        });

        Schema::create('quality_control_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('quality_control_id')->constrained('quality_controls')->cascadeOnDelete();
            $table->string('item_name', 180);
            $table->string('status', 15)->default('pass'); // pass | fail | na
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->string('event_type', 40); // booking_confirmed | dp_verified | estimate_sent | additional_work_requested | ready_for_pickup | invoice_issued
            $table->string('channel', 25)->default('in_app'); // in_app | email | whatsapp_manual
            $table->string('title', 180);
            $table->text('message');
            $table->string('recipient_name', 120)->nullable();
            $table->string('recipient_contact', 120)->nullable();
            $table->text('whatsapp_url')->nullable();
            $table->string('status', 20)->default('sent'); // draft | sent | read
            $table->timestamp('read_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'recipient_user_id', 'read_at'], 'idx_notif_recipient_unread');
            $table->index(['tenant_id', 'branch_id', 'event_type', 'created_at'], 'idx_notif_branch_event');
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
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('quality_control_items');
        Schema::dropIfExists('quality_controls');
        Schema::dropIfExists('fleet_users');

        Schema::table('fleet_companies', function (Blueprint $table): void {
            foreach (['payment_term_days', 'credit_limit', 'pic_name'] as $col) {
                if (Schema::hasColumn('fleet_companies', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
