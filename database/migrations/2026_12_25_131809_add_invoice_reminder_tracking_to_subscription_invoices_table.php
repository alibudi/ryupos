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
            $table->timestamp('reminder_15_days_sent_at')->nullable()->after('checkout_url');
            $table->index(['status', 'due_at', 'reminder_15_days_sent_at'], 'subscription_invoice_reminder_due_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->dropIndex('subscription_invoice_reminder_due_index');
            $table->dropColumn('reminder_15_days_sent_at');
        });
    }
};
