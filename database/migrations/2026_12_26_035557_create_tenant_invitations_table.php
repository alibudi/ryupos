<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenant_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('invited_by_membership_id');
            $table->string('role_scope', 20);
            $table->unsignedBigInteger('tenant_role_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('email');
            $table->char('token_hash', 64);
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by_membership_id')->nullable();
            $table->timestamp('resent_at')->nullable();
            $table->unsignedInteger('resent_count')->default(0);
            $table->timestamps();

            $table->unique(['token_hash'], 'tenant_invitations_token_hash_unique');
            $table->index(['tenant_id', 'email', 'status'], 'tenant_invitations_tenant_email_status_index');
            $table->index(['tenant_id', 'status', 'expires_at'], 'tenant_invitations_tenant_status_expires_index');

            $table->foreign(['tenant_id', 'invited_by_membership_id'], 'tenant_invitations_inviter_foreign')
                ->references(['tenant_id', 'id'])
                ->on('tenant_memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'revoked_by_membership_id'], 'tenant_invitations_revoker_foreign')
                ->references(['tenant_id', 'id'])
                ->on('tenant_memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'role_scope', 'tenant_role_id'], 'tenant_invitations_role_foreign')
                ->references(['tenant_id', 'scope', 'id'])
                ->on('tenant_roles')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'tenant_invitations_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore([
            [
                'code' => 'tenant.invitations.manage',
                'scope' => 'tenant',
                'name' => 'Manage tenant invitations',
                'description' => 'Create, list, resend, and revoke tenant workspace invitations.',
                'module' => 'core',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->where('code', 'tenant.invitations.manage')->pluck('id');
        DB::table('tenant_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        Schema::dropIfExists('tenant_invitations');
    }
};
