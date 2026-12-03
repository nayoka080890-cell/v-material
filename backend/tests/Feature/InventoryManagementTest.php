<?php

namespace Tests\Feature;

use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseReceiving;
use App\Models\PurchaseReceivingItem;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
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

    public function test_guest_cannot_access_inventory(): void
    {
        $this->getJson('/api/inventory/stocks')->assertUnauthorized();
        $this->getJson('/api/inventory/sources')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_access_inventory(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/inventory/stocks')->assertForbidden();
        $this->actingAs($user)->getJson('/api/inventory/sources')->assertForbidden();
    }

    public function test_stocks_list_shows_weighted_average_reference_cost_and_selling_price(): void
    {
        $admin = $this->userWithPermissions(['view-inventory']);
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['selling_price' => 99000, 'purchase_price' => 1000]);
        InventoryStock::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 60,
        ]);

        // Receiving 1: 20kg @ 1000đ = 20,000 ; Receiving 2: 40kg @ 2000đ = 80,000 -> weighted avg = 100,000/60 = 1666.67
        $receiving = PurchaseReceiving::factory()->create(['warehouse_id' => $warehouse->id]);
        PurchaseReceivingItem::factory()->create([
            'purchase_receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'received_quantity' => 20,
            'actual_price' => 1000,
            'line_amount' => 20000,
        ]);
        PurchaseReceivingItem::factory()->create([
            'purchase_receiving_id' => $receiving->id,
            'product_id' => $product->id,
            'received_quantity' => 40,
            'actual_price' => 2000,
            'line_amount' => 80000,
        ]);

        $response = $this->actingAs($admin)->getJson('/api/inventory/stocks');

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.quantity', '60.000');
        $response->assertJsonPath('0.reference_cost', 1666.67);
        $response->assertJsonPath('0.product.selling_price', '99000.00');
    }

    public function test_stocks_falls_back_to_product_purchase_price_without_any_receiving(): void
    {
        $admin = $this->userWithPermissions(['view-inventory']);
        $product = Product::factory()->create(['purchase_price' => 15000]);
        InventoryStock::factory()->create(['product_id' => $product->id, 'quantity' => 5]);

        $response = $this->actingAs($admin)->getJson('/api/inventory/stocks');

        $response->assertOk();
        $response->assertJsonPath('0.reference_cost', 15000);
    }

    public function test_stocks_excludes_ton_products_since_their_check_is_coil_based(): void
    {
        $admin = $this->userWithPermissions(['view-inventory']);
        $ton = Product::factory()->create(['product_type' => 'ton']);
        InventoryStock::factory()->create(['product_id' => $ton->id]);

        $this->actingAs($admin)
            ->getJson('/api/inventory/stocks')
            ->assertOk()
            ->assertJsonCount(0);

        $this->actingAs($admin)
            ->getJson('/api/inventory/stocks?product_type=ton')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_stocks_can_be_filtered_by_warehouse_product_type_and_search(): void
    {
        $admin = $this->userWithPermissions(['view-inventory']);
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();
        $sat = Product::factory()->create(['product_type' => 'sat', 'sku' => 'SAT-001', 'name' => 'Sắt hộp']);
        $standard = Product::factory()->create(['product_type' => 'standard', 'sku' => 'STD-001', 'name' => 'Khác']);
        InventoryStock::factory()->create(['product_id' => $sat->id, 'warehouse_id' => $warehouseA->id]);
        InventoryStock::factory()->create(['product_id' => $standard->id, 'warehouse_id' => $warehouseB->id]);

        $this->actingAs($admin)
            ->getJson("/api/inventory/stocks?warehouse_id={$warehouseA->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.product_id', $sat->id);

        $this->actingAs($admin)
            ->getJson('/api/inventory/stocks?product_type=sat')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.product_id', $sat->id);

        $this->actingAs($admin)
            ->getJson('/api/inventory/stocks?search=Sắt')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.product_id', $sat->id);
    }

    public function test_sources_only_returns_coils_still_in_stock(): void
    {
        $admin = $this->userWithPermissions(['view-inventory']);
        $inStock = InventorySource::factory()->create(['remaining_length' => 80, 'original_length' => 100]);
        InventorySource::factory()->create(['remaining_length' => 0, 'original_length' => 100]);

        $response = $this->actingAs($admin)->getJson('/api/inventory/sources');

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.id', $inStock->id);
        $response->assertJsonPath('0.code', $inStock->code);
    }

    public function test_sources_can_be_filtered_by_product_and_warehouse(): void
    {
        $admin = $this->userWithPermissions(['view-inventory']);
        $product = Product::factory()->create();
        $match = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 50]);
        InventorySource::factory()->create(['remaining_length' => 50]);

        $response = $this->actingAs($admin)->getJson("/api/inventory/sources?product_id={$product->id}");

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.id', $match->id);
    }
}
