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
        Schema::create('subscription_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider_code', 60);
            $table->string('provider_event_id', 160);
            $table->string('event_type', 100);
            $table->unsignedBigInteger('subscription_invoice_id')->nullable();
            $table->string('status', 20)->default('received');
            $table->json('safe_metadata')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->foreign('subscription_invoice_id')->references('id')->on('subscription_invoices')->nullOnDelete();
            $table->unique(['provider_code', 'provider_event_id'], 'subscription_webhook_provider_event_unique');
            $table->index(['status', 'received_at'], 'subscription_webhook_status_received_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_webhook_events');
    }
};
