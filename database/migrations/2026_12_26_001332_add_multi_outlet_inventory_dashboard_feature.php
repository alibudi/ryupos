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
        DB::table('platform_features')->insertUsing(
            ['platform_module_id', 'code', 'name', 'description', 'value_type', 'is_enabled', 'created_at', 'updated_at'],
            DB::table('platform_modules')
                ->selectRaw('id AS platform_module_id, ? AS code, ? AS name, ? AS description, ? AS value_type, ? AS is_enabled, ? AS created_at, ? AS updated_at', [
                    'inventory.multi_outlet_dashboard',
                    'Multi-outlet inventory dashboard',
                    'Inventory balance overview across tenant outlets.',
                    'boolean',
                    true,
                    now(),
                    now(),
                ])
                ->where('code', 'inventory'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('platform_features')->where('code', 'inventory.multi_outlet_dashboard')->delete();
    }
};
