<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->string('payment_provider_code', 60)->nullable()->after('idempotency_key');
            $table->string('payment_provider_reference', 160)->nullable()->after('payment_provider_code');
            $table->text('checkout_url')->nullable()->after('payment_provider_reference');
            $table->index(['payment_provider_code', 'payment_provider_reference'], 'subscription_invoice_provider_reference_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->dropIndex('subscription_invoice_provider_reference_index');
            $table->dropColumn(['payment_provider_code', 'payment_provider_reference', 'checkout_url']);
        });
    }
};
