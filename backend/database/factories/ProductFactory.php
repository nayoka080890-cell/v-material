<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => strtoupper($this->faker->unique()->bothify('SKU-####')),
            'name' => $this->faker->words(3, true),
            'category_id' => Category::factory(),
            'unit_id' => Unit::factory(),
            'purchase_unit_id' => null,
            'sale_unit_id' => null,
            'product_type' => 'standard',
            'specification' => null,
            'length' => null,
            'width' => null,
            'thickness' => null,
            'weight' => null,
            'purchase_price' => $this->faker->randomFloat(2, 1000, 100000),
            'selling_price' => $this->faker->randomFloat(2, 1000, 100000),
            'status' => 'active',
        ];
    }
}
