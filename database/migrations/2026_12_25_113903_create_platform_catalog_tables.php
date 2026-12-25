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
        Schema::create('platform_modules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('platform_features', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_module_id')->constrained('platform_modules')->restrictOnDelete();
            $table->string('code', 100)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('value_type', 20);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name');
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        $timestamp = now();
        DB::table('platform_modules')->insert([
            ['code' => 'inventory', 'name' => 'Inventory', 'description' => 'Product and stock management.', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['code' => 'point_of_sales', 'name' => 'Point of Sales', 'description' => 'Store checkout and sales management.', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
        ]);

        $inventoryModuleId = DB::table('platform_modules')->where('code', 'inventory')->value('id');
        $pointOfSalesModuleId = DB::table('platform_modules')->where('code', 'point_of_sales')->value('id');
        DB::table('platform_features')->insert([
            ['platform_module_id' => $inventoryModuleId, 'code' => 'inventory.basic', 'name' => 'Basic inventory', 'description' => null, 'value_type' => 'boolean', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['platform_module_id' => $inventoryModuleId, 'code' => 'inventory.outlets_limit', 'name' => 'Outlet limit', 'description' => null, 'value_type' => 'integer', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['platform_module_id' => $inventoryModuleId, 'code' => 'inventory.users_limit', 'name' => 'Active user limit', 'description' => null, 'value_type' => 'integer', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['platform_module_id' => $inventoryModuleId, 'code' => 'inventory.warehouses_limit', 'name' => 'Warehouse limit', 'description' => null, 'value_type' => 'integer', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['platform_module_id' => $pointOfSalesModuleId, 'code' => 'point_of_sales.checkout', 'name' => 'POS checkout', 'description' => null, 'value_type' => 'boolean', 'is_enabled' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform_features');
        Schema::dropIfExists('platform_modules');
    }
};
