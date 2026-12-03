<?php

namespace Database\Factories;

use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerReturnItem>
 */
class CustomerReturnItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_return_id' => CustomerReturn::factory(),
            'sales_order_item_id' => null,
            'product_id' => Product::factory(),
            'unit_id' => Unit::factory(),
            'quantity' => $this->faker->randomFloat(3, 1, 50),
            'unit_price' => $this->faker->randomFloat(2, 1000, 100000),
            'original_inventory_source_id' => null,
        ];
    }
}
