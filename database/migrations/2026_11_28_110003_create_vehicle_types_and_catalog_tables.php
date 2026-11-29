<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_types', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 30)->unique(); // mobil | motor | truk
            $table->string('name');
            $table->string('description')->nullable();
            $table->json('default_checklist_config')->nullable();
            $table->unsignedInteger('default_service_interval_km')->default(10000);
            $table->unsignedSmallInteger('default_service_interval_months')->default(6);
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });

        Schema::create('tenant_vehicle_types', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->constrained('vehicle_types')->restrictOnDelete();
            $table->boolean('is_enabled')->default(true);
            $table->string('custom_label')->nullable();
            $table->json('checklist_config')->nullable();
            $table->unsignedInteger('service_interval_km')->default(10000);
            $table->unsignedSmallInteger('service_interval_months')->default(6);
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'vehicle_type_id'], 'uk_tenant_vehicle_type');
        });

        Schema::create('vehicle_services', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->constrained('vehicle_types')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('category', 80)->nullable();
            $table->unsignedSmallInteger('standard_duration_minutes')->default(60);
            $table->decimal('base_price', 15, 2)->default(0);
            $table->boolean('is_taxable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'uk_vehicle_services_tenant_code');
            $table->index(['tenant_id', 'vehicle_type_id', 'is_active'], 'idx_vehicle_services_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_services');
        Schema::dropIfExists('tenant_vehicle_types');
        Schema::dropIfExists('vehicle_types');
    }
};
