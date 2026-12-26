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
        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedSmallInteger('tax_rate_basis_points')->default(0)->after('selling_price_idr');
        });

        Schema::table('pos_sale_items', function (Blueprint $table): void {
            $table->unsignedSmallInteger('tax_rate_basis_points')->default(0)->after('tax_idr');
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore([
            ['code' => 'pos.discounts.apply', 'scope' => 'branch', 'name' => 'Apply sale discounts', 'description' => 'Apply fixed amount discounts to sale items.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pos_sale_items', function (Blueprint $table): void {
            $table->dropColumn('tax_rate_basis_points');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('tax_rate_basis_points');
        });
        $permissionIds = DB::table('permissions')->where('code', 'pos.discounts.apply')->pluck('id');
        DB::table('tenant_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
