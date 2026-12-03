<?php

namespace Database\Factories;

use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\Product;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryNoteItem>
 */
class DeliveryNoteItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delivery_note_id' => DeliveryNote::factory(),
            'sales_order_item_id' => SalesOrderItem::factory(),
            'product_id' => Product::factory(),
            'unit_id' => Unit::factory(),
            'quantity' => $this->faker->randomFloat(3, 1, 100),
        ];
    }
}
