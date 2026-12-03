<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerReturnManagementTest extends TestCase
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

    public function test_guest_cannot_access_customer_returns(): void
    {
        $response = $this->getJson('/api/customer-returns');

        $response->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_return(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 10000]],
        ]);

        $response->assertForbidden();
    }

    public function test_standard_product_return_increases_inventory_stock(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-returns']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        $stock = InventoryStock::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 10000],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'CR-'));
        $response->assertJsonPath('total_amount', '50000.00');
        $this->assertSame('15.000', $stock->fresh()->quantity);
    }

    public function test_ton_product_return_creates_a_new_inventory_source_without_requiring_the_original(): void
    {
        // overview §48: Không bắt buộc quay lại source ban đầu.
        $admin = $this->userWithPermissions(['manage-customer-returns']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton', 'purchase_price' => 15000]);
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'unit_price' => 25000],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('inventory_sources', 1);
        $newSource = InventorySource::first();
        $this->assertSame('10.000', $newSource->remaining_length);
        $this->assertNull($newSource->purchase_receiving_item_id);
        $this->assertNull($newSource->parent_source_id);
        $this->assertTrue(str_starts_with($newSource->code, 'RT'));
        // Không có nguồn gốc tham chiếu -> dùng giá vốn tham khảo của Product.
        $this->assertSame('15000.00', $newSource->purchase_price_per_kg);
    }

    public function test_ton_return_can_optionally_reference_the_original_source_to_inherit_cost(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-returns']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $original = InventorySource::factory()->create([
            'product_id' => $product->id,
            'original_length' => 100,
            'original_weight' => 500,
            'remaining_length' => 70,
            'purchase_price_per_kg' => 20000,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 10,
                    'unit_price' => 25000,
                    'original_inventory_source_id' => $original->id,
                ],
            ],
        ]);

        $response->assertCreated();
        $newSource = InventorySource::where('id', '!=', $original->id)->first();
        $this->assertSame($original->id, $newSource->parent_source_id);
        $this->assertSame('20000.00', $newSource->purchase_price_per_kg);
        // Ước tính trọng lượng theo tỷ lệ: 10/100 * 500 = 50.
        $this->assertSame('50.000', $newSource->original_weight);
        // Nguồn gốc không bị thay đổi — chỉ là tham khảo giá vốn, không phải gộp ngược lại.
        $this->assertSame('70.000', $original->fresh()->remaining_length);
    }

    public function test_return_reduces_the_customers_remaining_receivable(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-returns', 'manage-customer-payments']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $so->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'selling_price' => 100,
        ]);

        $this->actingAs($admin)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 30],
            ],
        ])->assertCreated();

        $summary = $this->actingAs($admin)->getJson("/api/customer-payments/summary?customer_id={$customer->id}");

        $summary->assertOk();
        $summary->assertJsonPath('total_receivable', '100.00');
        $summary->assertJsonPath('total_returns', '30.00');
        $summary->assertJsonPath('remaining_receivable', '70.00');
    }

    public function test_sales_order_item_reference_must_belong_to_the_same_customer(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-returns']);
        $customer = Customer::factory()->create();
        $otherCustomer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();

        $otherSo = SalesOrder::factory()->create(['customer_id' => $otherCustomer->id]);
        $otherSoItem = $otherSo->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'selling_price' => 100,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [
                [
                    'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100,
                    'sales_order_item_id' => $otherSoItem->id,
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_only_ton_products_can_reference_an_original_inventory_source(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-returns']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        $tonProduct = Product::factory()->create(['product_type' => 'ton']);
        $source = InventorySource::factory()->create(['product_id' => $tonProduct->id]);

        $response = $this->actingAs($admin)->postJson('/api/customer-returns', [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'return_date' => '2026-10-10',
            'items' => [
                [
                    'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100,
                    'original_inventory_source_id' => $source->id,
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_user_with_permission_can_list_and_filter_returns(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-returns']);
        $customerA = Customer::factory()->create();
        \App\Models\CustomerReturn::factory()->create(['customer_id' => $customerA->id]);
        \App\Models\CustomerReturn::factory()->create();

        $this->actingAs($admin)->getJson('/api/customer-returns')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)
            ->getJson("/api/customer-returns?customer_id={$customerA->id}")
            ->assertOk()
            ->assertJsonCount(1);
    }
}
