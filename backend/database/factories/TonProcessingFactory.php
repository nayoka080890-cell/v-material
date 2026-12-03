<?php

namespace Database\Factories;

use App\Models\InventorySource;
use App\Models\Product;
use App\Models\TonProcessing;
use App\Models\TonProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TonProcessing>
 */
class TonProcessingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'PRO-'.$this->faker->unique()->numerify('######'),
            'source_inventory_source_id' => InventorySource::factory(),
            'output_product_id' => Product::factory(),
            'output_inventory_source_id' => InventorySource::factory(),
            'quantity_consumed' => $this->faker->randomFloat(3, 1, 100),
            'quantity_produced' => $this->faker->randomFloat(3, 1, 100),
            'length_per_sheet' => 4,
            'sheet_count' => 4,
            'ton_profile_id' => TonProfile::factory(),
            'processed_date' => $this->faker->date(),
            'notes' => null,
            'status' => 'active',
        ];
    }
}
