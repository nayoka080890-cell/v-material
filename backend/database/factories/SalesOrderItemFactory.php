<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesOrderItem>
 */
class SalesOrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_order_id' => SalesOrder::factory(),
            'product_id' => Product::factory(),
            'unit_id' => Unit::factory(),
            'quantity' => $this->faker->randomFloat(3, 1, 100),
            'selling_price' => $this->faker->randomFloat(2, 1000, 100000),
            'discount' => 0,
        ];
    }
}
