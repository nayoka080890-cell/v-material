<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportInventoryMovementsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissionNames): User
    {
        $role = Role::factory()->create();
        $role->permissions()->attach(
            collect($permissionNames)->map(fn (string $name) => Permission::factory()->create(['name' => $name])->id)
        );

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_guest_cannot_access_inventory_movements_report(): void
    {
        $response = $this->getJson('/api/reports/inventory-movements');

        $response->assertUnauthorized();
    }

    public function test_lists_movements_and_filters_by_type(): void
    {
        $admin = $this->userWithPermissions(['view-reports']);
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();

        InventoryMovement::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'type' => 'purchase_receiving', 'quantity' => 100,
        ]);
        InventoryMovement::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'type' => 'delivery', 'quantity' => -30,
        ]);

        $all = $this->actingAs($admin)->getJson('/api/reports/inventory-movements');
        $all->assertOk()->assertJsonCount(2);

        $filtered = $this->actingAs($admin)->getJson('/api/reports/inventory-movements?type=delivery');
        $filtered->assertOk()->assertJsonCount(1);
        $filtered->assertJsonPath('0.type', 'delivery');
        $filtered->assertJsonPath('0.quantity', '-30.000');
    }

    public function test_filters_by_product_warehouse_and_date_range(): void
    {
        $admin = $this->userWithPermissions(['view-reports']);
        $productA = Product::factory()->create();
        $productB = Product::factory()->create();
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();

        $inRange = InventoryMovement::factory()->create([
            'product_id' => $productA->id, 'warehouse_id' => $warehouseA->id, 'type' => 'inventory_adjustment',
        ]);
        $inRange->created_at = '2026-05-15';
        $inRange->save();

        InventoryMovement::factory()->create(['product_id' => $productB->id, 'warehouse_id' => $warehouseA->id]);
        InventoryMovement::factory()->create(['product_id' => $productA->id, 'warehouse_id' => $warehouseB->id]);

        $response = $this->actingAs($admin)->getJson(
            "/api/reports/inventory-movements?product_id={$productA->id}&warehouse_id={$warehouseA->id}".
            '&date_from=2026-05-01&date_to=2026-05-31'
        );

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.id', $inRange->id);
    }
}
