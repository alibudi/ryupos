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
        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('subscription_id');
            $table->foreignId('plan_version_id')->constrained('plan_versions')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('invoice_number', 40)->unique();
            $table->string('invoice_type', 20)->default('initial');
            $table->string('status', 20)->default('pending');
            $table->string('billing_interval', 20);
            $table->unsignedBigInteger('amount_idr');
            $table->char('currency', 3)->default('IDR');
            $table->json('plan_snapshot');
            $table->string('idempotency_key', 100)->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('period_started_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->unique(['tenant_id', 'id'], 'subscription_invoices_tenant_id_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'subscription_invoices_idempotency_unique');
            $table->foreign(['tenant_id', 'subscription_id'], 'subscription_invoices_tenant_subscription_fk')
                ->references(['tenant_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'created_at'], 'subscription_invoices_tenant_status_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
    }
};
