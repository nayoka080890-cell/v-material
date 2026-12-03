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

class InventoryAdjustmentManagementTest extends TestCase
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

    public function test_guest_cannot_access_inventory_adjustments(): void
    {
        $this->getJson('/api/inventory-adjustments')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_an_adjustment(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_change' => -2,
            'reason' => 'Kiểm kê thực tế',
        ]);

        $response->assertForbidden();
    }

    public function test_negative_adjustment_decreases_aggregate_stock_and_records_before_after(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        $warehouse = Warehouse::factory()->create();
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 100]);

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_change' => -2,
            'reason' => 'Kiểm kê thực tế thiếu 2',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('quantity_before', '100.000');
        $response->assertJsonPath('quantity_change', '-2.000');
        $response->assertJsonPath('quantity_after', '98.000');
        $response->assertJsonPath('user.id', $admin->id);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 98,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => 'inventory_adjustment',
            'quantity' => -2,
        ]);
    }

    public function test_positive_adjustment_increases_aggregate_stock_from_zero(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        $warehouse = Warehouse::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_change' => 10,
            'reason' => 'Phát hiện thừa hàng khi kiểm kê',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('quantity_before', '0.000');
        $response->assertJsonPath('quantity_after', '10.000');
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 10,
        ]);
    }

    public function test_adjustment_on_a_ton_coil_updates_remaining_length_only(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create(['product_type' => 'ton']);
        $warehouse = Warehouse::factory()->create();
        $source = InventorySource::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'remaining_length' => 100,
        ]);
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 500]);

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'inventory_source_id' => $source->id,
            'quantity_change' => -5,
            'reason' => 'Đo lại thấy cuộn ngắn hơn 5m',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('inventory_sources', [
            'id' => $source->id,
            'remaining_length' => 95,
        ]);
        // The kg aggregate is intentionally left untouched for source-based (meter) adjustments.
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 500,
        ]);
    }

    public function test_adjustment_cannot_make_quantity_negative(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        $warehouse = Warehouse::factory()->create();
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 3]);

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_change' => -5,
            'reason' => 'Thử điều chỉnh âm',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('quantity_change');
    }

    public function test_quantity_change_cannot_be_zero(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_change' => 0,
            'reason' => 'Không thay đổi gì',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('quantity_change');
    }

    public function test_reason_is_required(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity_change' => 5,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('reason');
    }

    public function test_non_ton_product_cannot_specify_an_inventory_source(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        $warehouse = Warehouse::factory()->create();
        $tonProduct = Product::factory()->create(['product_type' => 'ton']);
        $source = InventorySource::factory()->create(['product_id' => $tonProduct->id, 'warehouse_id' => $warehouse->id]);

        $response = $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'inventory_source_id' => $source->id,
            'quantity_change' => 5,
            'reason' => 'Không hợp lệ',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('inventory_source_id');
    }

    public function test_user_with_permission_can_list_and_filter_adjustments(): void
    {
        $admin = $this->userWithPermissions(['manage-inventory-adjustments']);
        $product = Product::factory()->create();
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        InventoryStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 10]);

        $this->actingAs($admin)->postJson('/api/inventory-adjustments', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouseA->id,
            'quantity_change' => -1,
            'reason' => 'Kiểm kê',
        ])->assertCreated();

        $this->actingAs($admin)->getJson('/api/inventory-adjustments')->assertOk()->assertJsonCount(1);
        $this->actingAs($admin)
            ->getJson("/api/inventory-adjustments?warehouse_id={$warehouseB->id}")
            ->assertOk()
            ->assertJsonCount(0);
    }
}
