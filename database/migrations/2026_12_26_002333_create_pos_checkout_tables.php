<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_registers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('code', 64);
            $table->string('name', 120);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['tenant_id', 'branch_id', 'code'], 'pos_registers_tenant_branch_code_unique');
            $table->unique(['tenant_id', 'id'], 'pos_registers_tenant_id_unique');
            $table->foreign(['tenant_id', 'branch_id'], 'pos_registers_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'warehouse_id'], 'pos_registers_tenant_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id', 'status'], 'pos_registers_branch_status_index');
        });

        Schema::create('pos_shifts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('register_id');
            $table->foreignId('cashier_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('opening_cash_idr');
            $table->unsignedBigInteger('expected_closing_cash_idr')->default(0);
            $table->unsignedBigInteger('counted_closing_cash_idr')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id'], 'pos_shifts_tenant_id_unique');
            $table->foreign(['tenant_id', 'register_id'], 'pos_shifts_tenant_register_foreign')
                ->references(['tenant_id', 'id'])->on('pos_registers')->restrictOnDelete();
            $table->index(['tenant_id', 'register_id', 'status'], 'pos_shifts_register_status_index');
            $table->index(['tenant_id', 'cashier_user_id', 'status'], 'pos_shifts_cashier_status_index');
        });

        Schema::create('pos_sales', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('register_id');
            $table->unsignedBigInteger('shift_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->foreignId('cashier_user_id')->constrained('users')->restrictOnDelete();
            $table->string('sale_number', 48);
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->string('status', 20)->default('completed');
            $table->unsignedBigInteger('subtotal_idr');
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('tax_idr')->default(0);
            $table->unsignedBigInteger('total_idr');
            $table->timestamp('sold_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'sale_number'], 'pos_sales_tenant_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'pos_sales_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'id'], 'pos_sales_tenant_id_unique');
            $table->foreign(['tenant_id', 'register_id'], 'pos_sales_tenant_register_foreign')
                ->references(['tenant_id', 'id'])->on('pos_registers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'shift_id'], 'pos_sales_tenant_shift_foreign')
                ->references(['tenant_id', 'id'])->on('pos_shifts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'pos_sales_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'warehouse_id'], 'pos_sales_tenant_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id', 'sold_at'], 'pos_sales_branch_sold_index');
            $table->index(['tenant_id', 'cashier_user_id', 'sold_at'], 'pos_sales_cashier_sold_index');
        });

        Schema::create('pos_sale_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name_snapshot', 180);
            $table->string('sku_snapshot', 100);
            $table->decimal('quantity', 15, 3);
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('tax_idr')->default(0);
            $table->unsignedBigInteger('line_total_idr');
            $table->timestamps();
            $table->foreign(['tenant_id', 'sale_id'], 'pos_sale_items_tenant_sale_foreign')
                ->references(['tenant_id', 'id'])->on('pos_sales')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'pos_sale_items_tenant_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->index(['tenant_id', 'sale_id'], 'pos_sale_items_sale_index');
        });

        Schema::create('pos_sale_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sale_id');
            $table->string('method', 20);
            $table->unsignedBigInteger('amount_idr');
            $table->unsignedBigInteger('cash_received_idr')->nullable();
            $table->unsignedBigInteger('change_idr')->default(0);
            $table->string('reference', 120)->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'sale_id'], 'pos_sale_payments_tenant_sale_foreign')
                ->references(['tenant_id', 'id'])->on('pos_sales')->restrictOnDelete();
            $table->index(['tenant_id', 'sale_id'], 'pos_sale_payments_sale_index');
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore([
            ['code' => 'pos.read', 'scope' => 'branch', 'name' => 'View POS and sales', 'description' => 'View POS terminal and sales history.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'pos.registers.manage', 'scope' => 'branch', 'name' => 'Manage POS registers', 'description' => 'Create and manage checkout registers.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'pos.shifts.open', 'scope' => 'branch', 'name' => 'Open POS shifts', 'description' => 'Open a cash shift and record opening cash.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'pos.checkout', 'scope' => 'branch', 'name' => 'Complete POS checkout', 'description' => 'Complete sales from an open register shift.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_payments');
        Schema::dropIfExists('pos_sale_items');
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('pos_shifts');
        Schema::dropIfExists('pos_registers');
        $permissionIds = DB::table('permissions')->whereIn('code', [
            'pos.read', 'pos.registers.manage', 'pos.shifts.open', 'pos.checkout',
        ])->pluck('id');
        DB::table('tenant_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
