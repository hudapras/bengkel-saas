<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_backup_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('backup_id', 80)->index();
            $table->string('scope', 100)->default('all-tenants');
            $table->string('storage_disk', 40)->default('local');
            $table->string('storage_path', 255)->nullable();
            $table->string('status', 20)->default('success')->index(); // success | failed
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('files_count')->default(0);
            $table->string('payload_checksum', 64)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Phase 5E — Indeks komposit terukur pada kolom pencarian & filter operasional utama
        Schema::table('customers', function (Blueprint $table): void {
            $table->index(['tenant_id', 'name'], 'idx_p5_customers_tenant_name');
            $table->index(['tenant_id', 'phone'], 'idx_p5_customers_tenant_phone');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->index(['tenant_id', 'plate_number'], 'idx_p5_vehicles_tenant_plate');
        });

        Schema::table('work_orders', function (Blueprint $table): void {
            $table->index(['tenant_id', 'branch_id', 'status', 'created_at'], 'idx_p5_wo_tenant_branch_status_dt');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->index(['tenant_id', 'branch_id', 'status', 'issued_at'], 'idx_p5_inv_tenant_branch_status_dt');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->index(['tenant_id', 'branch_id', 'sparepart_id', 'created_at'], 'idx_p5_sm_tenant_branch_part_dt');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex('idx_p5_sm_tenant_branch_part_dt');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex('idx_p5_inv_tenant_branch_status_dt');
        });

        Schema::table('work_orders', function (Blueprint $table): void {
            $table->dropIndex('idx_p5_wo_tenant_branch_status_dt');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropIndex('idx_p5_vehicles_tenant_plate');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex('idx_p5_customers_tenant_name');
            $table->dropIndex('idx_p5_customers_tenant_phone');
        });

        Schema::dropIfExists('system_backup_runs');
    }
};
