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
        Schema::create('tenant_role_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id');
            $table->string('role_scope', 20);
            $table->unsignedBigInteger('tenant_role_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();

            $table->primary(['tenant_id', 'tenant_role_id', 'permission_id'], 'tenant_role_permissions_primary');
            $table->foreign(['tenant_id', 'role_scope', 'tenant_role_id'], 'role_permissions_role_foreign')
                ->references(['tenant_id', 'scope', 'id'])
                ->on('tenant_roles')
                ->cascadeOnDelete();
            $table->foreign(['role_scope', 'permission_id'], 'role_permissions_permission_foreign')
                ->references(['scope', 'id'])
                ->on('permissions')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_role_permissions');
    }
};
