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
        Schema::create('tenant_onboarding_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 128);
            $table->char('request_hash', 64);
            $table->string('status', 20)->default('completed');
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'tenant_onboarding_requests_user_key_unique');
            $table->foreign(['tenant_id', 'branch_id'], 'tenant_onboarding_requests_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id'], 'tenant_onboarding_requests_tenant_branch_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_onboarding_requests');
    }
};
