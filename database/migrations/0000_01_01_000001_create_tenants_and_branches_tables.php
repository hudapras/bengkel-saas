<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('business_name')->nullable();
            $table->string('owner_name');
            $table->string('npwp', 50)->nullable();
            $table->string('email');
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp_number', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('logo')->nullable();
            $table->string('currency', 10)->default('IDR');
            $table->decimal('tax_percentage', 5, 2)->default(11.00);
            $table->string('timezone', 50)->default('Asia/Jakarta');
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->boolean('vehicle_integration_enabled')->default(true);
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('branch_code', 30);
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp_number', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('timezone', 50)->default('Asia/Jakarta');
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('slot_capacity_per_hour')->default(4);
            $table->json('operating_hours')->nullable();
            $table->string('wo_prefix', 20)->nullable();
            $table->string('invoice_prefix', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'branch_code'], 'uk_branches_tenant_code');
            $table->index(['tenant_id', 'status'], 'idx_branches_tenant_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
        Schema::dropIfExists('tenants');
    }
};
