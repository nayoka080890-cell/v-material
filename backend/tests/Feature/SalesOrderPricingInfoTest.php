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

class SalesOrderPricingInfoTest extends TestCase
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

    public function test_guest_cannot_access_pricing_info(): void
    {
        $response = $this->getJson('/api/sales-orders/pricing-info?product_id=1');

        $response->assertUnauthorized();
    }

    public function test_suggested_price_uses_product_selling_price_when_set(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['purchase_price' => 100000, 'selling_price' => 150000]);

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/pricing-info?product_id={$product->id}");

        $response->assertOk();
        $response->assertJsonPath('suggested_price', '150000.00');
    }

    public function test_suggested_price_falls_back_to_purchase_cost_times_110_percent_when_no_selling_price(): void
    {
        // Task 15 / overview §34: selling_price = 0 => đề xuất purchase cost x 110%.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['purchase_price' => 100000, 'selling_price' => 0]);

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/pricing-info?product_id={$product->id}");

        $response->assertOk();
        $response->assertJsonPath('suggested_price', '110000.00');
    }

    public function test_recent_customer_price_returns_the_latest_non_cancelled_order_price(): void
    {
        // BR-007: giá gần nhất khách đã mua chỉ mang tính tham khảo.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        $olderOrder = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $olderOrder->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'selling_price' => 100000,
        ]);

        $cancelledOrder = SalesOrder::factory()->create(['customer_id' => $customer->id, 'status' => 'cancelled']);
        $cancelledOrder->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'selling_price' => 999999,
        ]);

        $recentOrder = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $recentOrder->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'selling_price' => 125000,
        ]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/pricing-info?product_id={$product->id}&customer_id={$customer->id}"
        );

        $response->assertOk();
        $response->assertJsonPath('recent_customer_price', '125000.00');
    }

    public function test_recent_customer_price_is_null_when_customer_never_bought_the_product(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/pricing-info?product_id={$product->id}&customer_id={$customer->id}"
        );

        $response->assertOk();
        $response->assertJsonPath('recent_customer_price', null);
    }

    public function test_available_quantity_aggregates_stock_across_warehouses_for_standard_products(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => Warehouse::factory(), 'quantity' => 40]);
        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => Warehouse::factory(), 'quantity' => 20]);

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/pricing-info?product_id={$product->id}");

        $response->assertOk();
        $response->assertJsonPath('available_quantity', '60.000');
    }

    public function test_available_quantity_for_ton_products_sums_remaining_coil_length(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'ton']);
        InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 30]);
        InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 0]);

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/pricing-info?product_id={$product->id}");

        $response->assertOk();
        $response->assertJsonPath('available_quantity', '30.000');
    }

    public function test_shortage_is_warned_but_not_blocking_when_requested_exceeds_available(): void
    {
        // Task 16: Requested = 100, Available = 60 => Shortage = 40 (chỉ cảnh báo).
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        InventoryStock::factory()->create(['product_id' => $product->id, 'quantity' => 60]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/pricing-info?product_id={$product->id}&quantity=100"
        );

        $response->assertOk();
        $response->assertJsonPath('available_quantity', '60.000');
        $response->assertJsonPath('shortage', '40.000');
    }

    public function test_shortage_is_zero_when_stock_is_sufficient(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'standard']);
        InventoryStock::factory()->create(['product_id' => $product->id, 'quantity' => 100]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/pricing-info?product_id={$product->id}&quantity=60"
        );

        $response->assertOk();
        $response->assertJsonPath('shortage', '0.000');
    }

    public function test_shortage_is_null_when_quantity_not_provided(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create();

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/pricing-info?product_id={$product->id}");

        $response->assertOk();
        $response->assertJsonPath('shortage', null);
    }

    public function test_creating_a_sales_order_with_shortage_is_still_allowed(): void
    {
        // BR-005 / Task 16: shortage chỉ cảnh báo, không ngăn nhân viên tạo đơn.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        InventoryStock::factory()->create(['product_id' => $product->id, 'quantity' => 10]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 100, 'selling_price' => 50000],
            ],
        ]);

        $response->assertCreated();
    }
}
