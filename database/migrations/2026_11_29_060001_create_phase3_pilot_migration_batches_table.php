<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilot_migration_batches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entity_type', 40); // customers | vehicles | spareparts | suppliers | opening_balances
            $table->string('source_label', 255);
            $table->string('source_checksum', 64);
            $table->boolean('is_dry_run')->default(true);
            $table->string('status', 30)->default('dry_run_completed'); // dry_run_completed | committed | rolled_back
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->unsignedInteger('manual_review_count')->default(0);
            $table->json('created_ids_payload')->nullable();
            $table->json('errors_payload')->nullable();
            $table->json('manual_review_payload')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at');
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'entity_type', 'source_checksum', 'status'], 'idx_pilot_mig_idemp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pilot_migration_batches');
    }
};
