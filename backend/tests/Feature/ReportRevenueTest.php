<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportRevenueTest extends TestCase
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

    public function test_guest_cannot_access_revenue_report(): void
    {
        $response = $this->getJson('/api/reports/revenue');

        $response->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_access_revenue_report(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/reports/revenue');

        $response->assertForbidden();
    }

    private function confirmDelivery(Warehouse $warehouse, SalesOrder $so, $soItem, float $qty, User $admin, string $date = '2026-10-10'): int
    {
        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => $date,
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => $qty]],
        ]);
        $id = $create->json('id');
        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm")->assertOk();

        return $id;
    }

    public function test_revenue_and_gross_profit_for_a_standard_product_uses_weighted_average_purchase_cost(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes', 'view-reports']);
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();

        // Giá vốn tham khảo = bình quân gia quyền từ purchase_receiving_items: (100*10 + 100*20)/200 = 15/đơn vị.
        $po = PurchaseOrder::factory()->create(['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id]);
        $receiving = PurchaseReceiving::factory()->create(['purchase_order_id' => $po->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id]);
        $receiving->items()->create([
            'purchase_order_item_id' => $po->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 100, 'ordered_price' => 10])->id,
            'product_id' => $product->id, 'unit_id' => $unit->id,
            'received_quantity' => 100, 'actual_price' => 10, 'line_amount' => 1000,
        ]);
        $receiving->items()->create([
            'purchase_order_item_id' => $po->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 100, 'ordered_price' => 20])->id,
            'product_id' => $product->id, 'unit_id' => $unit->id,
            'received_quantity' => 100, 'actual_price' => 20, 'line_amount' => 2000,
        ]);

        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 200]);

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 50, 'discount' => 20]);

        $this->confirmDelivery($warehouse, $so, $soItem, 10, $admin);

        $response = $this->actingAs($admin)->getJson('/api/reports/revenue');

        $response->assertOk();
        // Revenue = (10*50 - 20) = 480.
        $response->assertJsonPath('total_revenue', '480.00');
        // Cost = 10 * 15 = 150.
        $response->assertJsonPath('total_cost', '150.00');
        $response->assertJsonPath('gross_profit', '330.00');
    }

    public function test_ton_product_cost_uses_actual_coil_purchase_price_not_reference_average(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes', 'view-reports']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $coil = InventorySource::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'remaining_length' => 50, 'purchase_price_per_kg' => 20000,
        ]);

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 30, 'selling_price' => 30000, 'discount' => 0]);
        // Delivery Note giờ luôn dùng đúng nguồn (cuộn) đã chốt từ lúc lập Sales Order.
        $soItem->sources()->create(['inventory_source_id' => $coil->id, 'quantity' => 30]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [[
                'sales_order_item_id' => $soItem->id,
                'quantity' => 30,
            ]],
        ]);
        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$create->json('id')}/confirm")->assertOk();

        $response = $this->actingAs($admin)->getJson('/api/reports/revenue');

        $response->assertOk();
        $response->assertJsonPath('total_revenue', '900000.00');
        // Cost = 30 * 20000 = 600000 (giá vốn thực tế của cuộn, không phải trung bình).
        $response->assertJsonPath('total_cost', '600000.00');
        $response->assertJsonPath('gross_profit', '300000.00');
    }

    public function test_pending_delivery_notes_do_not_count_towards_revenue(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes', 'view-reports']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50]);

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 100]);

        $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 10]],
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson('/api/reports/revenue');

        $response->assertOk();
        $response->assertJsonPath('total_revenue', '0.00');
    }

    public function test_date_range_filters_out_deliveries_outside_the_range(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes', 'view-reports']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50]);

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 100]);

        $this->confirmDelivery($warehouse, $so, $soItem, 10, $admin, '2026-01-01');

        $response = $this->actingAs($admin)->getJson('/api/reports/revenue?date_from=2026-02-01');

        $response->assertOk();
        $response->assertJsonPath('total_revenue', '0.00');
    }

    public function test_dashboard_revenue_groups_confirmed_deliveries_for_the_current_month(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 15)->startOfDay());
        $admin = $this->userWithPermissions(['manage-delivery-notes', 'view-reports', 'manage-customers']);
        $customer = Customer::factory()->create(['name' => 'Customer A']);
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard', 'name' => 'Product A']);
        $unit = Unit::factory()->create();
        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 100]);

        $order = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $item = $order->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 50, 'discount' => 20]);
        $this->confirmDelivery($warehouse, $order, $item, 4, $admin, '2026-10-10');
        $this->confirmDelivery($warehouse, $order, $item, 2, $admin, '2026-09-10');
        $customerB = Customer::factory()->create(['name' => 'Customer B']);
        $productB = Product::factory()->create(['product_type' => 'standard', 'name' => 'Product B']);
        InventoryStock::factory()->create(['product_id' => $productB->id, 'warehouse_id' => $warehouse->id, 'quantity' => 100]);
        $orderB = SalesOrder::factory()->create(['customer_id' => $customerB->id]);
        $itemB = $orderB->items()->create(['product_id' => $productB->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 50, 'discount' => 0]);
        $this->confirmDelivery($warehouse, $orderB, $itemB, 2, $admin, '2026-10-11');
        $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $orderB->id, 'warehouse_id' => $warehouse->id, 'delivered_date' => '2026-10-12',
            'items' => [['sales_order_item_id' => $itemB->id, 'quantity' => 1]],
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson('/api/dashboard/revenue');
        $response->assertOk()
            ->assertJsonPath('period_start', '2026-10-01')
            ->assertJsonPath('total_revenue', '292.00')
            ->assertJsonPath('daily.2026-10-10', '192.00')
            ->assertJsonPath('daily.2026-10-11', '100.00')
            ->assertJsonPath('customers.0.id', $customer->id)
            ->assertJsonPath('customers.0.revenue', '192.00')
            ->assertJsonPath('customers.1.id', $customerB->id)
            ->assertJsonPath('products.0.id', $product->id)
            ->assertJsonPath('products.0.revenue', '192.00')
            ->assertJsonPath('products.1.id', $productB->id);

        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::where('name', 'view-reports')->firstOrFail());
        $reportOnly = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($reportOnly)->getJson('/api/dashboard/revenue')
            ->assertOk()->assertJsonPath('customers', null)->assertJsonPath('total_revenue', '292.00');
    }
}
