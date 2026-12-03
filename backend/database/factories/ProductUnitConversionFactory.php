<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductUnitConversion>
 */
class ProductUnitConversionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'from_unit_id' => Unit::factory(),
            'to_unit_id' => Unit::factory(),
            'factor' => $this->faker->randomFloat(6, 0.1, 100),
            'note' => null,
        ];
    }
}
