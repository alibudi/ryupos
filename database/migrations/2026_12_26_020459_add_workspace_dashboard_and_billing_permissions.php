<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->insertOrIgnore([
            ['code' => 'dashboard.read', 'scope' => 'branch', 'name' => 'View outlet dashboard', 'description' => 'View the role-scoped outlet overview.', 'module' => 'core', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'subscription.billing.manage', 'scope' => 'tenant', 'name' => 'Manage subscription billing', 'description' => 'View and manage the tenant subscription and invoices.', 'module' => 'subscription', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('code', [
            'dashboard.read', 'subscription.billing.manage',
        ])->pluck('id');
        DB::table('tenant_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
