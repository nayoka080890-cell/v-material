<?php

namespace Database\Factories;

use App\Models\InventorySource;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderItemSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesOrderItemSource>
 */
class SalesOrderItemSourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_order_item_id' => SalesOrderItem::factory(),
            'inventory_source_id' => InventorySource::factory(),
            'quantity' => $this->faker->randomFloat(3, 1, 50),
        ];
    }
}
