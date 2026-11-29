<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_companies', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('npwp', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'uk_fleet_companies_tenant_code');
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->string('external_owner_id', 100)->nullable();
            $table->string('customer_code', 40);
            $table->string('customer_type', 20)->default('individual'); // individual | company
            $table->string('name');
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('pdp_consent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'customer_code'], 'uk_customers_tenant_code');
            $table->index(['tenant_id', 'name'], 'idx_customers_tenant_name');
            $table->index(['tenant_id', 'phone'], 'idx_customers_tenant_phone');
            $table->index(['tenant_id', 'customer_type'], 'idx_customers_tenant_type');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->after('default_branch_id')->constrained('customers')->nullOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->after('customer_id')->constrained('fleet_companies')->nullOnDelete();
        });

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('fleet_company_id')->nullable()->constrained('fleet_companies')->nullOnDelete();
            $table->string('external_vehicle_id', 100)->nullable();
            $table->foreignId('vehicle_type_id')->constrained('vehicle_types')->restrictOnDelete();
            $table->string('plate_number', 30);
            $table->string('vin', 64)->nullable();
            $table->string('brand', 80);
            $table->string('model', 100);
            $table->unsignedSmallInteger('production_year')->nullable();
            $table->string('color', 50)->nullable();
            $table->string('engine_number', 64)->nullable();
            $table->string('transmission', 30)->nullable();
            $table->string('fuel_type', 30)->nullable();
            $table->unsignedBigInteger('current_odometer')->default(0);
            $table->unsignedBigInteger('previous_odometer')->nullable();
            $table->boolean('odometer_needs_verification')->default(false);
            $table->string('odometer_verification_note')->nullable();
            $table->text('notes')->nullable();
            $table->string('integration_status', 30)->default('local_only');
            $table->timestamp('last_synced_at')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'plate_number'], 'idx_vehicles_tenant_plate');
            $table->index(['tenant_id', 'vin'], 'idx_vehicles_tenant_vin');
            $table->index(['tenant_id', 'customer_id'], 'idx_vehicles_tenant_customer');
            $table->index(['tenant_id', 'external_vehicle_id'], 'idx_vehicles_tenant_ext_id');
        });

        Schema::create('customer_vehicle_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('previous_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('new_customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('plate_number_snapshot', 30);
            $table->unsignedBigInteger('odometer_snapshot')->default(0);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'vehicle_id'], 'idx_vehicle_histories_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_vehicle_histories');
        Schema::dropIfExists('vehicles');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fleet_company_id');
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::dropIfExists('customers');
        Schema::dropIfExists('fleet_companies');
    }
};
