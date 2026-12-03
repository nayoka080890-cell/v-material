<?php

namespace Database\Factories;

use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierPaymentAllocation>
 */
class SupplierPaymentAllocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_payment_id' => SupplierPayment::factory(),
            'purchase_order_id' => null,
            'purchase_receiving_id' => null,
            'amount' => $this->faker->randomFloat(2, 1000, 100000),
        ];
    }
}
