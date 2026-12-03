<?php

namespace Tests\Feature;

use App\Models\Customer;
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

class SalesOrderManagementTest extends TestCase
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

    private function validPayload(): array
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        return [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 125000],
            ],
        ];
    }

    public function test_guest_cannot_access_sales_orders(): void
    {
        $response = $this->getJson('/api/sales-orders');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_sales_orders_permission_cannot_create_a_sales_order(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/sales-orders', $this->validPayload());

        $response->assertForbidden();
    }

    public function test_user_with_permission_can_create_a_sales_order_with_multiple_items(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->validPayload();
        $product2 = Product::factory()->create();
        $payload['items'][] = [
            'product_id' => $product2->id,
            'unit_id' => $payload['items'][0]['unit_id'],
            'quantity' => 5,
            'selling_price' => 90000,
            'discount' => 5000,
        ];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $response->assertJsonPath('status', 'pending');
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'SO-'));
        $this->assertCount(2, $response->json('items'));
        $this->assertDatabaseCount('sales_order_items', 2);
    }

    public function test_sales_order_requires_a_customer(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['customer_id', 'items']);
    }

    public function test_sales_order_requires_at_least_one_item(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->validPayload();
        $payload['items'] = [];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_creating_a_sales_order_does_not_change_inventory_stock(): void
    {
        // BR-004: tạo Sales Order không làm giảm tồn kho.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->validPayload();
        $product = Product::find($payload['items'][0]['product_id']);
        $warehouse = Warehouse::factory()->create();
        $stock = InventoryStock::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 50,
        ]);

        $this->actingAs($admin)->postJson('/api/sales-orders', $payload)->assertCreated();

        $this->assertSame('50.000', $stock->fresh()->quantity);
    }

    public function test_user_with_permission_can_list_and_filter_sales_orders(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customerA = Customer::factory()->create();
        SalesOrder::factory()->create(['customer_id' => $customerA->id]);
        SalesOrder::factory()->create();

        $this->actingAs($admin)->getJson('/api/sales-orders')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)
            ->getJson("/api/sales-orders?customer_id={$customerA->id}")
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_sales_orders_can_be_filtered_by_customer_name_and_creation_date(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create(['name' => 'Nguyen Van An', 'status' => 'inactive']);
        $otherCustomer = Customer::factory()->create(['name' => 'Other Customer']);
        $first = SalesOrder::factory()->create(['customer_id' => $customer->id, 'created_at' => '2026-11-30 00:00:00']);
        $last = SalesOrder::factory()->create(['customer_id' => $customer->id, 'created_at' => '2026-12-01 23:59:59']);
        SalesOrder::factory()->create(['customer_id' => $customer->id, 'created_at' => '2026-11-29 23:59:59']);
        SalesOrder::factory()->create(['customer_id' => $customer->id, 'created_at' => '2026-12-02 00:00:00']);
        SalesOrder::factory()->create(['customer_id' => $otherCustomer->id, 'created_at' => '2026-12-01 12:00:00']);

        $response = $this->actingAs($admin)->getJson('/api/sales-orders?customer_search=Van&date_from=2026-11-30&date_to=2026-12-01');

        $response->assertOk()->assertJsonCount(2);
        $this->assertEqualsCanonicalizing([$first->id, $last->id], array_column($response->json(), 'id'));
        $this->actingAs($admin)
            ->getJson('/api/sales-orders?'.http_build_query([
                'search' => $first->code,
                'status' => 'pending',
                'customer_id' => $customer->id,
                'customer_search' => 'Van',
                'date_from' => '2026-11-30',
                'date_to' => '2026-12-01',
            ]))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $first->id);
        $this->actingAs($admin)->getJson('/api/sales-orders?date_from=2026-12-02')->assertOk()->assertJsonCount(1);
        $this->actingAs($admin)->getJson('/api/sales-orders?date_to=2026-11-29')->assertOk()->assertJsonCount(1);
        $this->actingAs($admin)->getJson('/api/sales-orders?date_from=invalid')->assertUnprocessable()
            ->assertJsonValidationErrors('date_from');
    }

    public function test_sales_order_can_be_updated_while_still_pending(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $create = $this->actingAs($admin)->postJson('/api/sales-orders', $this->validPayload());
        $id = $create->json('id');

        $newPayload = $this->validPayload();
        $update = $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}", $newPayload);

        $update->assertOk();
        $this->assertCount(1, $update->json('items'));
        $this->assertDatabaseCount('sales_order_items', 1);
    }

    public function test_sales_order_cannot_be_updated_once_no_longer_pending(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $create = $this->actingAs($admin)->postJson('/api/sales-orders', $this->validPayload());
        $salesOrder = SalesOrder::find($create->json('id'));
        $salesOrder->update(['status' => 'cancelled']);

        $response = $this->actingAs($admin)->patchJson(
            "/api/sales-orders/{$salesOrder->id}",
            $this->validPayload()
        );

        $response->assertStatus(409);
    }

    public function test_sales_order_can_be_cancelled_but_not_twice(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $create = $this->actingAs($admin)->postJson('/api/sales-orders', $this->validPayload());
        $id = $create->json('id');

        $cancel = $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}/cancel");
        $cancel->assertOk();
        $cancel->assertJsonPath('status', 'cancelled');

        $secondCancel = $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}/cancel");
        $secondCancel->assertStatus(409);
    }
}
