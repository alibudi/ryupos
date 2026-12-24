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
        Schema::create('tenant_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('scope', 20);
            $table->string('status', 20)->default('active');
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'scope', 'slug'], 'tenant_roles_scope_slug_unique');
            $table->unique(['tenant_id', 'id'], 'tenant_roles_tenant_id_unique');
            $table->unique(['tenant_id', 'scope', 'id'], 'tenant_roles_tenant_scope_id_unique');
            $table->index(['tenant_id', 'scope', 'status'], 'tenant_roles_scope_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_roles');
    }
};
