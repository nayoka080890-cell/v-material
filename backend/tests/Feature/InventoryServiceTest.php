<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseReceiving;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_increase_creates_stock_and_a_positive_movement(): void
    {
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $receiving = PurchaseReceiving::factory()->create();

        app(InventoryService::class)->increase(
            $product->id,
            $warehouse->id,
            10.5,
            'purchase_receiving',
            PurchaseReceiving::class,
            $receiving->id
        );

        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 10.5,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => 'purchase_receiving',
            'quantity' => 10.5,
            'reference_type' => PurchaseReceiving::class,
            'reference_id' => $receiving->id,
        ]);
    }

    public function test_increase_twice_accumulates_quantity(): void
    {
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $receiving = PurchaseReceiving::factory()->create();
        $service = app(InventoryService::class);

        $service->increase($product->id, $warehouse->id, 10, 'purchase_receiving', PurchaseReceiving::class, $receiving->id);
        $service->increase($product->id, $warehouse->id, 5, 'purchase_receiving', PurchaseReceiving::class, $receiving->id);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 15,
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_decrease_subtracts_quantity_and_logs_a_negative_movement(): void
    {
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $receiving = PurchaseReceiving::factory()->create();
        $service = app(InventoryService::class);

        $service->increase($product->id, $warehouse->id, 20, 'purchase_receiving', PurchaseReceiving::class, $receiving->id);
        $service->decrease($product->id, $warehouse->id, 8, 'delivery', PurchaseReceiving::class, $receiving->id);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 12,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'type' => 'delivery',
            'quantity' => -8,
        ]);
    }
}
