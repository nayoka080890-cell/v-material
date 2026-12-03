<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerReturn>
 */
class CustomerReturnFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'CR-'.$this->faker->unique()->numerify('######'),
            'customer_id' => Customer::factory(),
            'warehouse_id' => Warehouse::factory(),
            'return_date' => $this->faker->date(),
            'notes' => null,
        ];
    }
}
