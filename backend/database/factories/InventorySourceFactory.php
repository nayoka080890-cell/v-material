<?php

namespace Database\Factories;

use App\Models\InventorySource;
use App\Models\Product;
use App\Models\PurchaseReceivingItem;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventorySource>
 */
class InventorySourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $originalLength = $this->faker->randomFloat(3, 50, 1000);

        return [
            'code' => 'C'.$this->faker->unique()->numerify('######'),
            'product_id' => Product::factory(),
            'warehouse_id' => Warehouse::factory(),
            'purchase_receiving_item_id' => PurchaseReceivingItem::factory(),
            'original_length' => $originalLength,
            'original_weight' => $this->faker->randomFloat(3, 100, 5000),
            'remaining_length' => $originalLength,
            'purchase_price_per_kg' => $this->faker->randomFloat(2, 1000, 100000),
            'status' => 'active',
        ];
    }
}
