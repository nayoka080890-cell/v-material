<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReceiving>
 */
class PurchaseReceivingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $purchaseOrder = PurchaseOrder::factory()->create();

        return [
            'code' => 'PR-'.$this->faker->unique()->numerify('######'),
            'purchase_order_id' => $purchaseOrder->id,
            'supplier_id' => $purchaseOrder->supplier_id,
            'warehouse_id' => $purchaseOrder->warehouse_id,
            'received_date' => $this->faker->date(),
            'total_amount' => 0,
            'prepaid_amount' => 0,
            'payment_due_date' => null,
            'notes' => null,
        ];
    }
}
