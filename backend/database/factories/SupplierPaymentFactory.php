<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierPayment>
 */
class SupplierPaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'SP-'.$this->faker->unique()->numerify('######'),
            'supplier_id' => Supplier::factory(),
            'amount' => $this->faker->randomFloat(2, 10000, 1000000),
            'payment_date' => $this->faker->date(),
            'method' => $this->faker->randomElement(['cash', 'bank_transfer']),
            'notes' => null,
        ];
    }
}
