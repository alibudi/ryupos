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
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('plan_version_id')->constrained('plan_versions')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('billing_interval', 20);
            $table->unsignedBigInteger('amount_idr');
            $table->char('currency', 3)->default('IDR');
            $table->json('plan_snapshot');
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_started_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->foreignId('pending_plan_version_id')->nullable()->constrained('plan_versions')->restrictOnDelete();
            $table->string('pending_billing_interval', 20)->nullable();
            $table->unsignedBigInteger('pending_amount_idr')->nullable();
            $table->json('pending_plan_snapshot')->nullable();
            $table->timestamp('pending_period_started_at')->nullable();
            $table->timestamp('pending_period_ends_at')->nullable();
            $table->unique(['tenant_id', 'id'], 'subscriptions_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'subscriptions_tenant_status_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
