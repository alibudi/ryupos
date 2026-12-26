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
            ['code' => 'inventory.adjustments.submit', 'scope' => 'tenant', 'name' => 'Submit inventory adjustments', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.adjustments.approve', 'scope' => 'tenant', 'name' => 'Approve inventory adjustments', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.opnames.submit', 'scope' => 'tenant', 'name' => 'Submit stock opname counts', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.opnames.approve', 'scope' => 'tenant', 'name' => 'Approve stock opname counts', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.transfers.manage', 'scope' => 'tenant', 'name' => 'Manage inventory transfers', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.reports.export', 'scope' => 'tenant', 'name' => 'Export inventory reports', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.dashboard.multi_outlet', 'scope' => 'tenant', 'name' => 'View inventory across tenant outlets', 'description' => null, 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('code', [
            'inventory.adjustments.submit',
            'inventory.adjustments.approve',
            'inventory.opnames.submit',
            'inventory.opnames.approve',
            'inventory.transfers.manage',
            'inventory.reports.export',
            'inventory.dashboard.multi_outlet',
        ])->pluck('id');

        DB::table('tenant_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
