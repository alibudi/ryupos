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
        Schema::create('branch_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('tenant_membership_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('role_scope', 20)->default('branch');
            $table->unsignedBigInteger('tenant_role_id');
            $table->timestamps();

            $table->unique(
                ['tenant_membership_id', 'branch_id', 'tenant_role_id'],
                'branch_role_assignments_membership_branch_role_unique',
            );
            $table->foreign(['tenant_id', 'tenant_membership_id'], 'branch_role_assignments_membership_foreign')
                ->references(['tenant_id', 'id'])
                ->on('tenant_memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'branch_role_assignments_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'role_scope', 'tenant_role_id'], 'branch_role_assignments_role_foreign')
                ->references(['tenant_id', 'scope', 'id'])
                ->on('tenant_roles')
                ->restrictOnDelete();

            $table->index(['tenant_id', 'tenant_membership_id'], 'branch_role_assignments_membership_index');
            $table->index(['tenant_id', 'branch_id'], 'branch_role_assignments_branch_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branch_role_assignments');
    }
};
