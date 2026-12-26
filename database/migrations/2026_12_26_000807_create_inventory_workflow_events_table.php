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
        Schema::create('inventory_workflow_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->string('event_type', 40);
            $table->string('reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->foreign(['tenant_id', 'warehouse_id'], 'inventory_workflow_events_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'subject_type', 'subject_id', 'created_at'], 'inventory_workflow_subject_history_index');
            $table->index(['tenant_id', 'warehouse_id', 'event_type', 'created_at'], 'inventory_workflow_warehouse_event_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_workflow_events');
    }
};
