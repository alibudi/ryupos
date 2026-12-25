<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->string('status', 20)->default('active');
            $table->unique(['tenant_id', 'slug'], 'product_categories_tenant_slug_unique');
            $table->unique(['tenant_id', 'id'], 'product_categories_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'product_categories_tenant_status_index');
            $table->timestamps();
        });

        Schema::create('inventory_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 80);
            $table->unsignedTinyInteger('decimal_places')->default(0);
            $table->string('status', 20)->default('active');
            $table->unique(['tenant_id', 'code'], 'inventory_units_tenant_code_unique');
            $table->unique(['tenant_id', 'id'], 'inventory_units_tenant_id_unique');
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 64);
            $table->string('name', 120);
            $table->string('status', 20)->default('active');
            $table->unique(['tenant_id', 'code'], 'warehouses_tenant_code_unique');
            $table->unique(['tenant_id', 'id'], 'warehouses_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'warehouses_tenant_status_index');
            $table->timestamps();
        });

        Schema::create('outlet_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->boolean('is_default')->default(false);
            $table->unique(['tenant_id', 'branch_id', 'warehouse_id'], 'outlet_warehouses_mapping_unique');
            $table->foreign(['tenant_id', 'branch_id'], 'outlet_warehouses_branch_foreign')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'warehouse_id'], 'outlet_warehouses_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id', 'is_default'], 'outlet_warehouses_default_index');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('inventory_unit_id');
            $table->string('name', 180);
            $table->string('sku', 100);
            $table->string('barcode', 100)->nullable();
            $table->unsignedBigInteger('purchase_price_idr')->default(0);
            $table->unsignedBigInteger('selling_price_idr')->default(0);
            $table->string('status', 20)->default('active');
            $table->unique(['tenant_id', 'sku'], 'products_tenant_sku_unique');
            $table->unique(['tenant_id', 'barcode'], 'products_tenant_barcode_unique');
            $table->unique(['tenant_id', 'id'], 'products_tenant_id_unique');
            $table->foreign(['tenant_id', 'product_category_id'], 'products_tenant_category_foreign')
                ->references(['tenant_id', 'id'])->on('product_categories')->restrictOnDelete();
            $table->foreign(['tenant_id', 'inventory_unit_id'], 'products_tenant_unit_foreign')
                ->references(['tenant_id', 'id'])->on('inventory_units')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'name'], 'products_tenant_status_name_index');
            $table->timestamps();
        });

        Schema::create('inventory_thresholds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('minimum_quantity', 15, 3)->default(0);
            $table->unique(['tenant_id', 'warehouse_id', 'product_id'], 'inventory_thresholds_tenant_warehouse_product_unique');
            $table->foreign(['tenant_id', 'warehouse_id'], 'inventory_thresholds_tenant_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'inventory_thresholds_tenant_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('inventory_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity_on_hand', 15, 3)->default(0);
            $table->unique(['tenant_id', 'warehouse_id', 'product_id'], 'inventory_balances_tenant_warehouse_product_unique');
            $table->foreign(['tenant_id', 'warehouse_id'], 'inventory_balances_tenant_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'inventory_balances_tenant_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('document_number', 40);
            $table->string('type', 20);
            $table->string('status', 20)->default('posted');
            $table->string('reference', 120)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->timestamp('posted_at');
            $table->unique(['tenant_id', 'document_number'], 'stock_documents_tenant_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'stock_documents_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'id'], 'stock_documents_tenant_id_unique');
            $table->foreign(['tenant_id', 'warehouse_id'], 'stock_documents_tenant_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'type', 'posted_at'], 'stock_documents_tenant_type_posted_index');
            $table->timestamps();
        });

        Schema::create('stock_document_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_document_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 3);
            $table->unique(['tenant_id', 'id'], 'stock_document_items_tenant_id_unique');
            $table->foreign(['tenant_id', 'stock_document_id'], 'stock_document_items_tenant_document_foreign')
                ->references(['tenant_id', 'id'])->on('stock_documents')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'stock_document_items_tenant_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->index(['tenant_id', 'stock_document_id'], 'stock_document_items_document_index');
            $table->timestamps();
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('stock_document_id');
            $table->unsignedBigInteger('stock_document_item_id');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('movement_type', 20);
            $table->string('direction', 10);
            $table->decimal('quantity', 15, 3);
            $table->timestamp('posted_at');
            $table->unique(['tenant_id', 'stock_document_item_id'], 'inventory_movements_document_item_unique');
            $table->foreign(['tenant_id', 'warehouse_id'], 'inventory_movements_tenant_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'inventory_movements_tenant_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_document_id'], 'inventory_movements_tenant_document_foreign')
                ->references(['tenant_id', 'id'])->on('stock_documents')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_document_item_id'], 'inventory_movements_tenant_document_item_foreign')
                ->references(['tenant_id', 'id'])->on('stock_document_items')->restrictOnDelete();
            $table->index(['tenant_id', 'warehouse_id', 'product_id', 'posted_at'], 'inventory_movements_stock_card_index');
            $table->timestamps();
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore([
            ['code' => 'inventory.read', 'scope' => 'tenant', 'name' => 'View inventory', 'description' => 'View products, warehouses, balances, and movements.', 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.products.manage', 'scope' => 'tenant', 'name' => 'Manage inventory products', 'description' => 'Manage products, categories, and units.', 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.warehouses.manage', 'scope' => 'tenant', 'name' => 'Manage inventory warehouses', 'description' => 'Manage warehouses and outlet mappings.', 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inventory.stocks.post', 'scope' => 'tenant', 'name' => 'Post stock documents', 'description' => 'Post opening, receipt, and issue stock documents.', 'module' => 'inventory', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('stock_document_items');
        Schema::dropIfExists('stock_documents');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('inventory_thresholds');
        Schema::dropIfExists('products');
        Schema::dropIfExists('outlet_warehouses');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('inventory_units');
        Schema::dropIfExists('product_categories');
        $inventoryPermissionIds = DB::table('permissions')->whereIn('code', [
            'inventory.read',
            'inventory.products.manage',
            'inventory.warehouses.manage',
            'inventory.stocks.post',
        ])->pluck('id');
        DB::table('tenant_role_permissions')->whereIn('permission_id', $inventoryPermissionIds)->delete();
        DB::table('permissions')->whereIn('id', $inventoryPermissionIds)->delete();
    }
};
