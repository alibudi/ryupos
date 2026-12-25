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
        Schema::create('warehouse_user_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('tenant_membership_id');
            $table->unique(['tenant_id', 'warehouse_id', 'tenant_membership_id'], 'warehouse_user_assignments_unique');
            $table->foreign(['tenant_id', 'warehouse_id'], 'warehouse_user_assignments_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'tenant_membership_id'], 'warehouse_user_assignments_membership_foreign')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->index(['tenant_id', 'tenant_membership_id'], 'warehouse_user_assignments_membership_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('warehouse_user_assignments');
    }
};
