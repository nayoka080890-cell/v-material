<?php

namespace Tests\Feature;

use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseTransferManagementTest extends TestCase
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

    public function test_guest_cannot_access_warehouse_transfers(): void
    {
        $this->getJson('/api/warehouse-transfers')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_transfer(): void
    {
        $user = User::factory()->create();
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ]);

        $response->assertForbidden();
    }

    public function test_full_coil_transfer_preserves_the_same_source_identity(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $source = InventorySource::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouseA->id,
            'original_length' => 100,
            'remaining_length' => 100,
        ]);
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 100]);

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'inventory_source_id' => $source->id, 'quantity' => 100]],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('inventory_sources', 1);
        $this->assertDatabaseHas('inventory_sources', [
            'id' => $source->id,
            'code' => $source->code,
            'warehouse_id' => $warehouseB->id,
            'remaining_length' => 100,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouseA->id,
            'quantity' => 0,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouseB->id,
            'quantity' => 100,
        ]);
    }

    public function test_partial_coil_transfer_splits_off_a_linked_child_source(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $source = InventorySource::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouseA->id,
            'original_length' => 100,
            'original_weight' => 500,
            'remaining_length' => 100,
            'purchase_price_per_kg' => 20000,
        ]);
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 500]);

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'inventory_source_id' => $source->id, 'quantity' => 20]],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('inventory_sources', 2);
        $this->assertDatabaseHas('inventory_sources', [
            'id' => $source->id,
            'warehouse_id' => $warehouseA->id,
            'remaining_length' => 80,
        ]);
        $this->assertDatabaseHas('inventory_sources', [
            'parent_source_id' => $source->id,
            'warehouse_id' => $warehouseB->id,
            'original_length' => 20,
            'remaining_length' => 20,
            'original_weight' => 100, // 20/100 * 500
            'purchase_price_per_kg' => 20000,
        ]);
    }

    public function test_coil_transfer_cannot_exceed_remaining_length(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $source = InventorySource::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouseA->id,
            'remaining_length' => 10,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'inventory_source_id' => $source->id, 'quantity' => 50]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_ton_product_transfer_requires_an_inventory_source(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'quantity' => 10]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_aggregate_stock_transfer_moves_quantity_between_warehouses(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'sat']);
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 60]);

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'quantity' => 15]],
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouseA->id,
            'quantity' => 45,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouseB->id,
            'quantity' => 15,
        ]);
    }

    public function test_aggregate_stock_transfer_cannot_exceed_available_quantity(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 5]);

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'quantity' => 10]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_from_and_to_warehouse_must_differ(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouse->id,
            'to_warehouse_id' => $warehouse->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('to_warehouse_id');
    }

    public function test_user_with_permission_can_list_and_filter_transfers(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouse-transfers']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 10]);

        $this->actingAs($admin)->postJson('/api/warehouse-transfers', [
            'from_warehouse_id' => $warehouseA->id,
            'to_warehouse_id' => $warehouseB->id,
            'transferred_date' => '2026-10-01',
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])->assertCreated();

        $this->actingAs($admin)->getJson('/api/warehouse-transfers')->assertOk()->assertJsonCount(1);
        $this->actingAs($admin)
            ->getJson("/api/warehouse-transfers?from_warehouse_id={$warehouseA->id}")
            ->assertOk()
            ->assertJsonCount(1);
        $this->actingAs($admin)
            ->getJson('/api/warehouse-transfers?from_warehouse_id=999999')
            ->assertOk()
            ->assertJsonCount(0);
    }
}
