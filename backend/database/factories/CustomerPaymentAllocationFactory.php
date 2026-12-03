<?php

namespace Database\Factories;

use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerPaymentAllocation>
 */
class CustomerPaymentAllocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_payment_id' => CustomerPayment::factory(),
            'sales_order_id' => SalesOrder::factory(),
            'amount' => $this->faker->randomFloat(2, 1000, 100000),
        ];
    }
}
