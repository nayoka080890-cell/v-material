<?php

namespace Database\Factories;

use App\Models\DeliveryNoteItem;
use App\Models\DeliveryNoteItemSource;
use App\Models\InventorySource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryNoteItemSource>
 */
class DeliveryNoteItemSourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delivery_note_item_id' => DeliveryNoteItem::factory(),
            'inventory_source_id' => InventorySource::factory(),
            'quantity' => $this->faker->randomFloat(3, 1, 50),
        ];
    }
}
