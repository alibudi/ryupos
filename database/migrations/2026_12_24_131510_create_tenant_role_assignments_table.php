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
        Schema::create('tenant_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('tenant_membership_id');
            $table->string('role_scope', 20)->default('tenant');
            $table->unsignedBigInteger('tenant_role_id');
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'tenant_membership_id', 'tenant_role_id'],
                'tenant_role_assignments_membership_role_unique',
            );
            $table->foreign(['tenant_id', 'tenant_membership_id'], 'tenant_role_assignments_membership_foreign')
                ->references(['tenant_id', 'id'])
                ->on('tenant_memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'role_scope', 'tenant_role_id'], 'tenant_role_assignments_role_foreign')
                ->references(['tenant_id', 'scope', 'id'])
                ->on('tenant_roles')
                ->restrictOnDelete();

            $table->index(['tenant_id', 'tenant_membership_id'], 'tenant_role_assignments_membership_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_role_assignments');
    }
};
