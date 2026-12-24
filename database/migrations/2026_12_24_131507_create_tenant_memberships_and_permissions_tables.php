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
        Schema::create('tenant_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id'], 'memberships_tenant_user_unique');
            $table->unique(['tenant_id', 'id'], 'memberships_tenant_id_unique');
            $table->index(['user_id', 'status'], 'memberships_user_status_index');
            $table->index(['tenant_id', 'status'], 'memberships_tenant_status_index');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 120)->unique('permissions_code_unique');
            $table->string('scope', 20);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('module', 64)->nullable();
            $table->timestamps();

            $table->unique(['scope', 'id'], 'permissions_scope_id_unique');
            $table->index(['scope', 'module'], 'permissions_scope_module_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('tenant_memberships');
    }
};
