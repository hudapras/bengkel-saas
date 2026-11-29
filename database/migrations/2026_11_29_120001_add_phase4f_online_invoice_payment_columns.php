<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('gateway_provider', 40)->nullable()->after('payment_method');
            $table->string('provider_transaction_id', 120)->nullable()->after('gateway_provider')->index();
            $table->json('gateway_payload')->nullable()->after('notes');
            $table->timestamp('expires_at')->nullable()->after('paid_at');
        });

        Schema::table('payment_webhook_logs', function (Blueprint $table): void {
            $table->foreignId('invoice_id')
                ->nullable()
                ->after('booking_payment_id')
                ->constrained('invoices')
                ->nullOnDelete();
            $table->foreignId('payment_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained('payments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_webhook_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_id');
            $table->dropConstrainedForeignId('invoice_id');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['gateway_provider', 'provider_transaction_id', 'gateway_payload', 'expires_at']);
        });
    }
};
