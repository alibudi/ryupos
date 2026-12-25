<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\InventoryMovement;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\StockDocument;
use App\Models\Modules\Inventory\Models\StockDocumentItem;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryMovement>
 */
class InventoryMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'warehouse_id' => Warehouse::factory(),
            'product_id' => Product::factory(),
            'stock_document_id' => StockDocument::factory(),
            'stock_document_item_id' => StockDocumentItem::factory(),
            'actor_user_id' => User::factory(),
            'movement_type' => 'RECEIPT',
            'direction' => 'in',
            'quantity' => '1.000',
            'posted_at' => now(),
        ];
    }
}
