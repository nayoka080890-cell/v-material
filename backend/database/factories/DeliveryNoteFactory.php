<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryNote>
 */
class DeliveryNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'DN-'.$this->faker->unique()->numerify('######'),
            'sales_order_id' => SalesOrder::factory(),
            'customer_id' => Customer::factory(),
            'warehouse_id' => Warehouse::factory(),
            'delivered_date' => $this->faker->date(),
            'status' => 'pending',
            'notes' => null,
        ];
    }
}
