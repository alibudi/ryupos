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
        Schema::create('tenant_audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('actor_membership_id')->nullable();
            $table->string('event_name', 100);
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->string('description')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'actor_membership_id'], 'tenant_audit_events_actor_membership_foreign')
                ->references(['tenant_id', 'id'])
                ->on('tenant_memberships')
                ->restrictOnDelete();
            $table->index(['tenant_id', 'occurred_at'], 'tenant_audit_events_tenant_occurred_index');
            $table->index(['tenant_id', 'event_name', 'occurred_at'], 'tenant_audit_events_tenant_event_index');
            $table->index(['tenant_id', 'subject_type', 'subject_id'], 'tenant_audit_events_tenant_subject_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_audit_events');
    }
};
