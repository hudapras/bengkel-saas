<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Konfigurasi wajib QC & template checklist QC per jenis kendaraan
        Schema::table('tenant_vehicle_types', function (Blueprint $table): void {
            if (! Schema::hasColumn('tenant_vehicle_types', 'qc_required')) {
                $table->boolean('qc_required')->default(true)->after('checklist_config');
            }
            if (! Schema::hasColumn('tenant_vehicle_types', 'qc_checklist_config')) {
                $table->json('qc_checklist_config')->nullable()->after('qc_required');
            }
        });

        // 2. Penguatan Quality Control: siklus percobaan (attempt), snapshot template historis, & foto bukti QC
        Schema::table('quality_controls', function (Blueprint $table): void {
            if (! Schema::hasColumn('quality_controls', 'attempt_number')) {
                $table->unsignedSmallInteger('attempt_number')->default(1)->after('qc_number');
            }
            if (! Schema::hasColumn('quality_controls', 'checklist_template_snapshot')) {
                $table->json('checklist_template_snapshot')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('quality_controls', 'photo_tenant_file_id')) {
                $table->foreignId('photo_tenant_file_id')->nullable()->after('checklist_template_snapshot')->constrained('tenant_files')->nullOnDelete();
            }
        });

        Schema::table('quality_control_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('quality_control_items', 'photo_tenant_file_id')) {
                $table->foreignId('photo_tenant_file_id')->nullable()->after('notes')->constrained('tenant_files')->nullOnDelete();
            }
        });

        // 3. Penanda tugas perbaikan ulang (Rework QC) pada penugasan mekanik
        Schema::table('mechanic_assignments', function (Blueprint $table): void {
            if (! Schema::hasColumn('mechanic_assignments', 'rework_count')) {
                $table->unsignedSmallInteger('rework_count')->default(0)->after('actual_minutes');
            }
            if (! Schema::hasColumn('mechanic_assignments', 'rework_notes')) {
                $table->text('rework_notes')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('mechanic_assignments', 'last_rework_qc_id')) {
                $table->foreignId('last_rework_qc_id')->nullable()->after('rework_notes')->constrained('quality_controls')->nullOnDelete();
            }
        });

        // 4. Penguatan Purchasing: alur status PO lengkap, idempotensi & lampiran GRN, barang rusak/kurang & retur pemasok
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn('purchase_orders', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('purchase_orders', 'ordered_at')) {
                $table->timestamp('ordered_at')->nullable()->after('approved_at');
            }
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            if (! Schema::hasColumn('goods_receipts', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->after('grn_number');
                $table->unique(['tenant_id', 'idempotency_key'], 'uk_goods_receipts_tenant_idem');
            }
            if (! Schema::hasColumn('goods_receipts', 'attachment_tenant_file_id')) {
                $table->foreignId('attachment_tenant_file_id')->nullable()->after('notes')->constrained('tenant_files')->nullOnDelete();
            }
        });

        Schema::table('goods_receipt_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('goods_receipt_items', 'qty_damaged')) {
                $table->decimal('qty_damaged', 12, 2)->default(0)->after('qty_received');
            }
            if (! Schema::hasColumn('goods_receipt_items', 'qty_short')) {
                $table->decimal('qty_short', 12, 2)->default(0)->after('qty_damaged');
            }
            if (! Schema::hasColumn('goods_receipt_items', 'qty_returned_to_supplier')) {
                $table->decimal('qty_returned_to_supplier', 12, 2)->default(0)->after('qty_short');
            }
            if (! Schema::hasColumn('goods_receipt_items', 'condition_notes')) {
                $table->string('condition_notes', 500)->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipt_items', function (Blueprint $table): void {
            foreach (['condition_notes', 'qty_returned_to_supplier', 'qty_short', 'qty_damaged'] as $col) {
                if (Schema::hasColumn('goods_receipt_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            if (Schema::hasColumn('goods_receipts', 'attachment_tenant_file_id')) {
                $table->dropConstrainedForeignId('attachment_tenant_file_id');
            }
            if (Schema::hasColumn('goods_receipts', 'idempotency_key')) {
                $table->dropUnique('uk_goods_receipts_tenant_idem');
                $table->dropColumn('idempotency_key');
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table): void {
            foreach (['ordered_at', 'approved_at', 'submitted_at'] as $col) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('mechanic_assignments', function (Blueprint $table): void {
            if (Schema::hasColumn('mechanic_assignments', 'last_rework_qc_id')) {
                $table->dropConstrainedForeignId('last_rework_qc_id');
            }
            foreach (['rework_notes', 'rework_count'] as $col) {
                if (Schema::hasColumn('mechanic_assignments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('quality_control_items', function (Blueprint $table): void {
            if (Schema::hasColumn('quality_control_items', 'photo_tenant_file_id')) {
                $table->dropConstrainedForeignId('photo_tenant_file_id');
            }
        });

        Schema::table('quality_controls', function (Blueprint $table): void {
            if (Schema::hasColumn('quality_controls', 'photo_tenant_file_id')) {
                $table->dropConstrainedForeignId('photo_tenant_file_id');
            }
            foreach (['checklist_template_snapshot', 'attempt_number'] as $col) {
                if (Schema::hasColumn('quality_controls', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('tenant_vehicle_types', function (Blueprint $table): void {
            foreach (['qc_checklist_config', 'qc_required'] as $col) {
                if (Schema::hasColumn('tenant_vehicle_types', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
