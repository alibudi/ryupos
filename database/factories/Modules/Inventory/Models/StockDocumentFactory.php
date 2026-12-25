<?php

namespace Database\Factories\Modules\Inventory\Models;

use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\StockDocument;
use App\Models\Modules\Inventory\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StockDocument>
 */
class StockDocumentFactory extends Factory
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
            'actor_user_id' => User::factory(),
            'document_number' => 'STK-'.now()->format('Ymd').'-'.strtoupper(Str::random(8)),
            'type' => 'receipt',
            'status' => 'posted',
            'idempotency_key' => (string) Str::uuid(),
            'posted_at' => now(),
        ];
    }
}
