<?php

namespace Database\Factories;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryMovement>
 */
class InventoryMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'warehouse_id' => Warehouse::factory(),
            'type' => 'purchase_receiving',
            'quantity' => $this->faker->randomFloat(3, 1, 100),
            'reference_type' => 'App\\Models\\PurchaseReceiving',
            'reference_id' => 1,
            'note' => null,
        ];
    }
}
