<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseReceiving;
use App\Models\PurchaseReceivingItem;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReceivingItem>
 */
class PurchaseReceivingItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_receiving_id' => PurchaseReceiving::factory(),
            'purchase_order_item_id' => PurchaseOrderItem::factory(),
            'product_id' => Product::factory(),
            'unit_id' => Unit::factory(),
            'received_quantity' => $this->faker->randomFloat(3, 1, 100),
            'pricing_quantity' => null,
            'actual_price' => $this->faker->randomFloat(2, 1000, 100000),
            'line_amount' => 0,
        ];
    }
}
