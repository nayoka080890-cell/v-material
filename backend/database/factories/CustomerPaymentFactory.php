<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerPayment>
 */
class CustomerPaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'CP-'.$this->faker->unique()->numerify('######'),
            'customer_id' => Customer::factory(),
            'amount' => $this->faker->randomFloat(2, 10000, 1000000),
            'payment_date' => $this->faker->date(),
            'method' => $this->faker->randomElement(['cash', 'bank_transfer']),
            'notes' => null,
        ];
    }
}
