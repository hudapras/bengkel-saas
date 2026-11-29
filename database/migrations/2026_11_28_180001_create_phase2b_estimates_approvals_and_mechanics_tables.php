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
            $table->decimal('approval_limit_amount', 15, 2)->nullable()->after('address');
        });

        Schema::create('estimates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('work_order_id')->unique('uk_estimates_wo_once')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->string('estimate_number', 50);
            $table->unsignedInteger('current_version_number')->default(1);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedBigInteger('approved_version_id')->nullable();
            $table->string('status', 30)->default('draft'); // draft | waiting_approval | approved | rejected | cancelled
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'estimate_number'], 'uk_estimates_tenant_number');
            $table->index(['tenant_id', 'branch_id', 'status'], 'idx_estimates_branch_status');
        });

        Schema::create('estimate_versions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('previous_version_id')->nullable()->constrained('estimate_versions')->nullOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('version_code', 16); // V1, V2, V3
            $table->string('status', 30)->default('draft'); // draft | sent | approved | rejected | superseded
            $table->decimal('subtotal_services', 15, 2)->default(0);
            $table->decimal('subtotal_parts', 15, 2)->default(0);
            $table->decimal('additional_fees', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('previous_approved_total', 15, 2)->default(0);
            $table->boolean('requires_new_approval')->default(true);
            $table->text('revision_reason')->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['estimate_id', 'version_number'], 'uk_estimate_versions_number');
            $table->index(['tenant_id', 'work_order_id', 'version_number'], 'idx_est_versions_wo');
        });

        Schema::table('estimates', function (Blueprint $table): void {
            $table->foreign('current_version_id', 'fk_estimates_current_ver')
                ->references('id')->on('estimate_versions')->nullOnDelete();
            $table->foreign('approved_version_id', 'fk_estimates_approved_ver')
                ->references('id')->on('estimate_versions')->nullOnDelete();
        });

        Schema::create('estimate_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            $table->foreignId('estimate_version_id')->constrained('estimate_versions')->cascadeOnDelete();
            $table->foreignId('work_order_item_id')->nullable()->constrained('work_order_items')->nullOnDelete();
            $table->string('item_type', 20); // service | sparepart | additional_fee
            $table->unsignedBigInteger('source_item_id')->nullable();
            $table->string('item_code_snapshot', 60)->nullable();
            $table->string('item_name', 180);
            $table->text('description')->nullable();
            $table->decimal('qty', 12, 2)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->boolean('is_additional')->default(false);
            $table->string('approval_status', 20)->default('pending'); // pending | approved | rejected
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['estimate_version_id', 'sort_order'], 'idx_estimate_items_ver_sort');
        });

        Schema::create('estimate_approval_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            $table->foreignId('estimate_version_id')->constrained('estimate_versions')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique('uk_est_approval_token_hash');
            $table->string('otp_hash');
            $table->string('recipient_type', 30)->default('customer'); // customer | fleet_pic
            $table->string('recipient_name', 150);
            $table->string('recipient_contact', 120)->nullable();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->timestamp('otp_verified_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['estimate_version_id', 'expires_at'], 'idx_est_tokens_ver_exp');
        });

        Schema::create('estimate_approvals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            $table->foreignId('estimate_version_id')->constrained('estimate_versions')->cascadeOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('estimate_approval_tokens')->nullOnDelete();
            $table->string('decision', 20); // approved | rejected
            $table->string('channel', 30); // customer_portal | fleet_portal | otp_link | sa_manual
            $table->string('confirmation_media', 30)->nullable(); // portal | otp_web | phone_call | in_person | whatsapp_reply
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_name', 150);
            $table->string('approver_role_label', 80);
            $table->string('approver_contact', 120)->nullable();
            $table->decimal('total_amount_snapshot', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->index(['tenant_id', 'work_order_id', 'decided_at'], 'idx_est_approvals_wo');
        });

        Schema::create('mechanic_assignments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('work_order_item_id')->nullable()->constrained('work_order_items')->nullOnDelete();
            $table->foreignId('mechanic_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->string('assignment_role', 30)->default('lead'); // lead | assistant | specialist
            $table->string('status', 30)->default('assigned'); // assigned | in_progress | paused | completed | cancelled
            $table->unsignedInteger('estimated_minutes')->nullable();
            $table->unsignedInteger('actual_minutes')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'mechanic_id', 'status'], 'idx_mech_assign_user_status');
            $table->index(['tenant_id', 'work_order_id'], 'idx_mech_assign_wo');
        });

        Schema::create('mechanic_work_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('mechanic_assignment_id')->nullable()->constrained('mechanic_assignments')->nullOnDelete();
            $table->foreignId('work_order_item_id')->nullable()->constrained('work_order_items')->nullOnDelete();
            $table->foreignId('mechanic_id')->constrained('users')->restrictOnDelete();
            $table->string('client_draft_uuid', 64)->nullable();
            $table->string('log_type', 30); // start | pause | resume | complete | progress_note | additional_finding | part_request | checklist
            $table->timestamp('logged_at');
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->text('notes')->nullable();
            $table->json('checklist_payload')->nullable();
            $table->json('requested_items_payload')->nullable();
            $table->foreignId('photo_tenant_file_id')->nullable()->constrained('tenant_files')->nullOnDelete();
            $table->string('followup_status', 30)->default('none'); // none | pending_sa_review | converted_to_estimate | dismissed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('converted_estimate_version_id')->nullable()->constrained('estimate_versions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_draft_uuid'], 'uk_mech_logs_tenant_draft_uuid');
            $table->index(['tenant_id', 'work_order_id', 'logged_at'], 'idx_mech_logs_wo_time');
        });

        // Sinkronisasi otomatis permission Phase 2B pada database eksisting bila sudah ter-seed
        if (Schema::hasTable('permissions') && Permission::query()->exists()) {
            RbacCatalog::syncPermissionsAndPlatformRole();
            Tenant::withoutGlobalScopes()->each(function (Tenant $tenant): void {
                RbacCatalog::provisionTenantRoles($tenant, true);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mechanic_work_logs');
        Schema::dropIfExists('mechanic_assignments');
        Schema::dropIfExists('estimate_approvals');
        Schema::dropIfExists('estimate_approval_tokens');
        Schema::dropIfExists('estimate_items');

        Schema::table('estimates', function (Blueprint $table): void {
            $table->dropForeign('fk_estimates_current_ver');
            $table->dropForeign('fk_estimates_approved_ver');
        });

        Schema::dropIfExists('estimate_versions');
        Schema::dropIfExists('estimates');

        Schema::table('fleet_companies', function (Blueprint $table): void {
            $table->dropColumn('approval_limit_amount');
        });
    }
};
