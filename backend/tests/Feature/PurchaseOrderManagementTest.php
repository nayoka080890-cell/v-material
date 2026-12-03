<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderManagementTest extends TestCase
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
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        return [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'expected_delivery_date' => '2026-10-01',
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'ordered_price' => 25000],
            ],
        ];
    }

    public function test_guest_cannot_access_purchase_orders(): void
    {
        $response = $this->getJson('/api/purchase-orders');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_purchase_orders_permission_cannot_create_a_purchase_order(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/purchase-orders', $this->validPayload());

        $response->assertForbidden();
    }

    public function test_user_with_permission_can_create_a_purchase_order_with_multiple_items(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $payload = $this->validPayload();
        $product2 = Product::factory()->create();
        $payload['items'][] = [
            'product_id' => $product2->id,
            'unit_id' => $payload['items'][0]['unit_id'],
            'quantity' => 5,
            'ordered_price' => 10000,
        ];

        $response = $this->actingAs($admin)->postJson('/api/purchase-orders', $payload);

        $response->assertCreated();
        $response->assertJsonPath('status', 'ordered');
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'PO-'));
        $this->assertCount(2, $response->json('items'));
        $this->assertDatabaseCount('purchase_order_items', 2);
    }

    public function test_purchase_order_requires_at_least_one_item(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $payload = $this->validPayload();
        $payload['items'] = [];

        $response = $this->actingAs($admin)->postJson('/api/purchase-orders', $payload);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_purchase_order_does_not_require_supplier_warehouse_or_valid_items(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);

        $response = $this->actingAs($admin)->postJson('/api/purchase-orders', []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['supplier_id', 'warehouse_id', 'items']);
    }

    public function test_user_with_permission_can_list_and_filter_purchase_orders(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $supplierA = Supplier::factory()->create();
        PurchaseOrder::factory()->create(['supplier_id' => $supplierA->id]);
        PurchaseOrder::factory()->create();

        $this->actingAs($admin)->getJson('/api/purchase-orders')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)
            ->getJson("/api/purchase-orders?supplier_id={$supplierA->id}")
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_purchase_order_can_be_updated_while_still_ordered(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $create = $this->actingAs($admin)->postJson('/api/purchase-orders', $this->validPayload());
        $id = $create->json('id');

        $newPayload = $this->validPayload();
        $update = $this->actingAs($admin)->patchJson("/api/purchase-orders/{$id}", $newPayload);

        $update->assertOk();
        $this->assertCount(1, $update->json('items'));
        $this->assertDatabaseCount('purchase_order_items', 1);
    }

    public function test_purchase_order_cannot_be_updated_once_no_longer_ordered(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $create = $this->actingAs($admin)->postJson('/api/purchase-orders', $this->validPayload());
        $purchaseOrder = PurchaseOrder::find($create->json('id'));
        $purchaseOrder->update(['status' => 'received']);

        $response = $this->actingAs($admin)->patchJson(
            "/api/purchase-orders/{$purchaseOrder->id}",
            $this->validPayload()
        );

        $response->assertStatus(409);
    }

    public function test_purchase_order_can_be_cancelled_but_not_twice(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $create = $this->actingAs($admin)->postJson('/api/purchase-orders', $this->validPayload());
        $id = $create->json('id');

        $cancel = $this->actingAs($admin)->patchJson("/api/purchase-orders/{$id}/cancel");
        $cancel->assertOk();
        $cancel->assertJsonPath('status', 'cancelled');

        $secondCancel = $this->actingAs($admin)->patchJson("/api/purchase-orders/{$id}/cancel");
        $secondCancel->assertStatus(409);
    }
}
