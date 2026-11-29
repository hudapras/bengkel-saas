<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_divisions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fleet_company_id')->constrained('fleet_companies')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['fleet_company_id', 'code'], 'fleet_divisions_company_code_unique');
            $table->index(['tenant_id', 'fleet_company_id']);
        });

        Schema::table('fleet_users', function (Blueprint $table): void {
            $table->foreignId('fleet_division_id')
                ->nullable()
                ->after('fleet_company_id')
                ->constrained('fleet_divisions')
                ->nullOnDelete();
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->foreignId('fleet_division_id')
                ->nullable()
                ->after('fleet_company_id')
                ->constrained('fleet_divisions')
                ->nullOnDelete();
        });

        Schema::create('fleet_vehicle_placement_histories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fleet_company_id')->constrained('fleet_companies')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('from_division_id')->nullable()->constrained('fleet_divisions')->nullOnDelete();
            $table->foreignId('to_division_id')->nullable()->constrained('fleet_divisions')->nullOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['fleet_company_id', 'vehicle_id'], 'fleet_placement_company_vehicle_idx');
        });

        Schema::create('fleet_approval_tiers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fleet_company_id')->constrained('fleet_companies')->cascadeOnDelete();
            $table->unsignedTinyInteger('tier_level');
            $table->string('tier_name', 120);
            $table->decimal('min_amount', 15, 2)->default(0);
            $table->decimal('max_amount', 15, 2)->nullable();
            $table->string('required_fleet_role', 40)->default('pic_approver');
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['fleet_company_id', 'tier_level'], 'fleet_approval_tiers_company_level_unique');
        });

        Schema::create('estimate_tier_approvals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('fleet_company_id')->constrained('fleet_companies')->cascadeOnDelete();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            $table->foreignId('estimate_version_id')->constrained('estimate_versions')->cascadeOnDelete();
            $table->foreignId('fleet_approval_tier_id')->nullable()->constrained('fleet_approval_tiers')->nullOnDelete();
            $table->unsignedTinyInteger('tier_level');
            $table->string('tier_name_snapshot', 120);
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_name', 150);
            $table->string('decision', 20);
            $table->decimal('amount_snapshot', 15, 2);
            $table->text('notes')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->unique(['estimate_version_id', 'tier_level'], 'estimate_tier_approvals_ver_level_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_tier_approvals');
        Schema::dropIfExists('fleet_approval_tiers');
        Schema::dropIfExists('fleet_vehicle_placement_histories');

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fleet_division_id');
        });

        Schema::table('fleet_users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fleet_division_id');
        });

        Schema::dropIfExists('fleet_divisions');
    }
};
