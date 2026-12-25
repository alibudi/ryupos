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
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('subscription_invoice_id');
            $table->string('provider_code', 60);
            $table->string('provider_payment_id', 160)->nullable();
            $table->string('status', 20);
            $table->unsignedBigInteger('amount_idr');
            $table->char('currency', 3)->default('IDR');
            $table->timestamp('paid_at')->nullable();
            $table->json('safe_metadata')->nullable();
            $table->foreign(['tenant_id', 'subscription_invoice_id'], 'subscription_payments_invoice_fk')
                ->references(['tenant_id', 'id'])->on('subscription_invoices')->restrictOnDelete();
            $table->unique(['provider_code', 'provider_payment_id'], 'subscription_payments_provider_ref_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'subscription_payments_tenant_status_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
