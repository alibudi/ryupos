<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_control_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('document_number', 40);
            $table->string('type', 20);
            $table->string('status', 20)->default('draft');
            $table->string('reference', 120)->nullable();
            $table->string('reason', 255);
            $table->string('rejection_reason', 255)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->timestamp('snapshot_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->unique(['tenant_id', 'document_number'], 'inventory_control_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'inventory_control_idempotency_unique');
            $table->unique(['tenant_id', 'id'], 'inventory_control_tenant_id_unique');
            $table->foreign(['tenant_id', 'warehouse_id'], 'inventory_control_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'type', 'status', 'created_at'], 'inventory_control_status_index');
            $table->timestamps();
        });

        Schema::create('inventory_control_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('inventory_control_document_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('snapshot_quantity', 15, 3)->nullable();
            $table->unsignedBigInteger('snapshot_movement_id')->nullable();
            $table->decimal('counted_quantity', 15, 3)->nullable();
            $table->decimal('adjustment_quantity', 15, 3)->nullable();
            $table->unique(['tenant_id', 'id'], 'inventory_control_items_tenant_id_unique');
            $table->unique(['tenant_id', 'inventory_control_document_id', 'product_id'], 'inventory_control_product_unique');
            $table->foreign(['tenant_id', 'inventory_control_document_id'], 'inventory_control_items_document_foreign')
                ->references(['tenant_id', 'id'])->on('inventory_control_documents')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'inventory_control_items_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('source_warehouse_id');
            $table->unsignedBigInteger('destination_warehouse_id');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('dispatched_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('transfer_number', 40);
            $table->string('status', 20)->default('submitted');
            $table->string('reference', 120)->nullable();
            $table->string('reason', 255);
            $table->string('rejection_reason', 255)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->timestamp('submitted_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->unique(['tenant_id', 'transfer_number'], 'stock_transfers_tenant_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'stock_transfers_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'id'], 'stock_transfers_tenant_id_unique');
            $table->foreign(['tenant_id', 'source_warehouse_id'], 'stock_transfers_source_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'destination_warehouse_id'], 'stock_transfers_destination_warehouse_foreign')
                ->references(['tenant_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'submitted_at'], 'stock_transfers_status_index');
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 3);
            $table->unique(['tenant_id', 'stock_transfer_id', 'product_id'], 'stock_transfer_items_product_unique');
            $table->foreign(['tenant_id', 'stock_transfer_id'], 'stock_transfer_items_transfer_foreign')
                ->references(['tenant_id', 'id'])->on('stock_transfers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'], 'stock_transfer_items_product_foreign')
                ->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('inventory_control_items');
        Schema::dropIfExists('inventory_control_documents');
    }
};
