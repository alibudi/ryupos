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
        Schema::table('pos_sale_items', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'pos_sale_items_tenant_id_unique');
        });

        Schema::table('pos_shifts', function (Blueprint $table): void {
            $table->foreignId('closed_by_user_id')->nullable()->after('counted_closing_cash_idr')
                ->constrained('users')->nullOnDelete();
            $table->bigInteger('closing_variance_idr')->nullable()->after('closed_by_user_id');
        });

        Schema::create('pos_sale_returns', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sale_id');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('return_number', 48);
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->string('reason', 255);
            $table->string('refund_method', 20);
            $table->unsignedBigInteger('refund_amount_idr');
            $table->string('refund_reference', 120)->nullable();
            $table->timestamp('returned_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'return_number'], 'pos_sale_returns_tenant_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'pos_sale_returns_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'id'], 'pos_sale_returns_tenant_id_unique');
            $table->foreign(['tenant_id', 'sale_id'], 'pos_sale_returns_tenant_sale_foreign')
                ->references(['tenant_id', 'id'])->on('pos_sales')->restrictOnDelete();
            $table->index(['tenant_id', 'sale_id', 'returned_at'], 'pos_sale_returns_sale_returned_index');
        });

        Schema::create('pos_sale_return_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 3);
            $table->unsignedBigInteger('subtotal_idr');
            $table->unsignedBigInteger('discount_idr');
            $table->unsignedBigInteger('tax_idr');
            $table->unsignedBigInteger('refund_amount_idr');
            $table->boolean('restocked')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'sale_return_id', 'sale_item_id'], 'pos_sale_return_items_once_unique');
            $table->foreign(['tenant_id', 'sale_return_id'], 'pos_sale_return_items_tenant_return_foreign')
                ->references(['tenant_id', 'id'])->on('pos_sale_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'sale_item_id'], 'pos_sale_return_items_tenant_sale_item_foreign')
                ->references(['tenant_id', 'id'])->on('pos_sale_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'pos_sale_return_items_tenant_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->index(['tenant_id', 'sale_item_id'], 'pos_sale_return_items_item_index');
        });

        Schema::create('pos_cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('shift_id');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('amount_idr');
            $table->string('reason', 255);
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'pos_cash_movements_tenant_idempotency_unique');
            $table->foreign(['tenant_id', 'shift_id'], 'pos_cash_movements_tenant_shift_foreign')
                ->references(['tenant_id', 'id'])->on('pos_shifts')->restrictOnDelete();
            $table->index(['tenant_id', 'shift_id', 'recorded_at'], 'pos_cash_movements_shift_recorded_index');
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore([
            ['code' => 'pos.returns.manage', 'scope' => 'branch', 'name' => 'Manage POS returns', 'description' => 'Create authorized sale returns and refunds.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'pos.shifts.close', 'scope' => 'branch', 'name' => 'Close POS shifts', 'description' => 'Reconcile and close a POS shift.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'pos.cash.movements.manage', 'scope' => 'branch', 'name' => 'Manage POS cash movements', 'description' => 'Record cash in and cash out for a POS shift.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'pos.reports.read', 'scope' => 'branch', 'name' => 'View POS reports', 'description' => 'View and export outlet POS reports.', 'module' => 'point_of_sales', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_cash_movements');
        Schema::dropIfExists('pos_sale_return_items');
        Schema::dropIfExists('pos_sale_returns');
        Schema::table('pos_shifts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closed_by_user_id');
            $table->dropColumn('closing_variance_idr');
        });
        Schema::table('pos_sale_items', function (Blueprint $table): void {
            $table->dropUnique('pos_sale_items_tenant_id_unique');
        });
        $permissionIds = DB::table('permissions')->whereIn('code', [
            'pos.returns.manage', 'pos.shifts.close', 'pos.cash.movements.manage', 'pos.reports.read',
        ])->pluck('id');
        DB::table('tenant_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
