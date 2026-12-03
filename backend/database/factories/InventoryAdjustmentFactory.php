<?php

namespace Database\Factories;

use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryAdjustment>
 */
class InventoryAdjustmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'ADJ-'.$this->faker->unique()->numerify('######'),
            'product_id' => Product::factory(),
            'warehouse_id' => Warehouse::factory(),
            'inventory_source_id' => null,
            'quantity_before' => 10,
            'quantity_change' => -2,
            'quantity_after' => 8,
            'reason' => $this->faker->sentence(),
            'user_id' => User::factory(),
        ];
    }
}
