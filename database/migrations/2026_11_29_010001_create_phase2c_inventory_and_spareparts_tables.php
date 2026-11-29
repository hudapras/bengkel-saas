<?php

use App\Models\Permission;
use App\Models\Tenant;
use App\Support\RbacCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sparepart_categories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('sparepart_categories')->nullOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'uk_sparepart_cat_tenant_code');
        });

        Schema::create('spareparts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('sparepart_categories')->nullOnDelete();
            $table->string('sku', 60);
            $table->string('barcode', 80)->nullable();
            $table->string('name', 180);
            $table->string('brand', 80)->nullable();
            $table->string('unit', 30)->default('pcs');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->decimal('selling_price', 15, 2)->default(0);
            $table->decimal('default_min_stock', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'sku'], 'uk_spareparts_tenant_sku');
            $table->index(['tenant_id', 'barcode'], 'idx_spareparts_tenant_barcode');
            $table->index(['tenant_id', 'name'], 'idx_spareparts_tenant_name');
        });

        Schema::create('branch_inventories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('sparepart_id')->constrained('spareparts')->cascadeOnDelete();
            $table->decimal('qty_on_hand', 12, 2)->default(0);
            $table->decimal('qty_reserved', 12, 2)->default(0);
            $table->decimal('min_stock', 12, 2)->default(0);
            $table->decimal('average_cost', 15, 2)->default(0);
            $table->string('rack_location', 60)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'sparepart_id'], 'uk_branch_inventories_part');
            $table->index(['tenant_id', 'branch_id', 'qty_on_hand', 'min_stock'], 'idx_branch_inv_low_stock');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE branch_inventories ADD CONSTRAINT chk_branch_inv_non_negative CHECK (qty_on_hand >= 0 AND qty_reserved >= 0 AND qty_on_hand >= qty_reserved)'
            );
        }

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('branch_inventory_id')->constrained('branch_inventories')->cascadeOnDelete();
            $table->foreignId('sparepart_id')->constrained('spareparts')->restrictOnDelete();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('work_order_item_id')->nullable()->constrained('work_order_items')->nullOnDelete();
            $table->foreignId('estimate_version_id')->nullable()->constrained('estimate_versions')->nullOnDelete();
            $table->decimal('qty_requested', 12, 2);
            $table->decimal('qty_reserved', 12, 2)->default(0);
            $table->decimal('qty_consumed', 12, 2)->default(0);
            $table->decimal('qty_returned', 12, 2)->default(0);
            $table->decimal('qty_released', 12, 2)->default(0);
            $table->string('status', 30)->default('reserved'); // reserved | partial_shortage | partially_consumed | consumed | released
            $table->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'work_order_id', 'status'], 'idx_stock_res_wo_status');
            $table->index(['branch_id', 'sparepart_id', 'status'], 'idx_stock_res_branch_part');
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('branch_inventory_id')->constrained('branch_inventories')->cascadeOnDelete();
            $table->foreignId('sparepart_id')->constrained('spareparts')->restrictOnDelete();
            $table->string('movement_number', 50);
            $table->string('movement_type', 35); // opening_balance | stock_in | stock_out | reservation | reservation_release | wo_consumption | wo_return | stock_adjustment | stock_transfer_out | stock_transfer_in
            $table->decimal('qty_change', 12, 2)->default(0);
            $table->decimal('reserved_change', 12, 2)->default(0);
            $table->decimal('qty_before', 12, 2)->default(0);
            $table->decimal('qty_after', 12, 2)->default(0);
            $table->decimal('reserved_before', 12, 2)->default(0);
            $table->decimal('reserved_after', 12, 2)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'movement_number'], 'uk_stock_movements_tenant_num');
            $table->index(['tenant_id', 'branch_id', 'sparepart_id', 'id'], 'idx_stock_movements_card');
        });

        Schema::create('stock_opnames', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('opname_number', 50);
            $table->date('opname_date');
            $table->string('status', 30)->default('pending_approval'); // draft | pending_approval | approved | rejected | cancelled
            $table->foreignId('counted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'opname_number'], 'uk_stock_opnames_tenant_num');
            $table->index(['tenant_id', 'branch_id', 'status'], 'idx_stock_opnames_branch_status');
        });

        Schema::create('stock_opname_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('stock_opname_id')->constrained('stock_opnames')->cascadeOnDelete();
            $table->foreignId('sparepart_id')->constrained('spareparts')->restrictOnDelete();
            $table->decimal('system_qty', 12, 2);
            $table->decimal('reserved_qty_snapshot', 12, 2)->default(0);
            $table->decimal('physical_qty', 12, 2);
            $table->decimal('variance_qty', 12, 2);
            $table->decimal('unit_cost_snapshot', 15, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('transfer_number', 50);
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('status', 30)->default('in_transit'); // draft | in_transit | received | cancelled
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('receive_notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'transfer_number'], 'uk_stock_transfers_tenant_num');
            $table->index(['tenant_id', 'from_branch_id', 'status'], 'idx_stock_trf_from_status');
            $table->index(['tenant_id', 'to_branch_id', 'status'], 'idx_stock_trf_to_status');
        });

        Schema::create('stock_transfer_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('sparepart_id')->constrained('spareparts')->restrictOnDelete();
            $table->decimal('qty_requested', 12, 2);
            $table->decimal('qty_dispatched', 12, 2)->default(0);
            $table->decimal('qty_received', 12, 2)->default(0);
            $table->decimal('unit_cost_snapshot', 15, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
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
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('branch_inventories');
        Schema::dropIfExists('spareparts');
        Schema::dropIfExists('sparepart_categories');
    }
};
