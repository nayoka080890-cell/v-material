<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventorySource;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Delivery Note tự động tạo ngay sau khi lập Sales Order (trừ khi tick "Giao hàng sau"). Sales Order
// chưa có field chọn kho nên dùng tạm kho active đầu tiên trong hệ thống (SalesOrderController).
class SalesOrderAutoDeliveryNoteTest extends TestCase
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

    public function test_creating_a_sales_order_auto_generates_a_pending_delivery_note_for_the_full_quantity(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 25000],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('delivery_note.warehouse_id', $warehouse->id);
        $response->assertJsonPath('delivery_note.status', 'pending');
        $this->assertDatabaseCount('delivery_notes', 1);
        $soItemId = SalesOrderItem::where('sales_order_id', $response->json('id'))->value('id');
        $this->assertDatabaseHas('delivery_note_items', [
            'sales_order_item_id' => $soItemId,
            'quantity' => '10.000',
        ]);
    }

    public function test_deliver_later_flag_skips_auto_generating_a_delivery_note(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        Warehouse::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'deliver_later' => true,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 25000],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('delivery_notes', 0);
    }

    public function test_no_delivery_note_is_auto_created_when_no_warehouse_exists_yet(): void
    {
        // Hệ thống chưa có kho nào — bỏ qua bước tự động tạo Delivery Note, đơn vẫn được lưu bình thường.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 25000],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('delivery_notes', 0);
    }

    public function test_sales_order_creation_is_rolled_back_when_a_ton_lines_coil_is_in_a_different_warehouse(): void
    {
        // "Kho đầu tiên" (id nhỏ nhất) không khớp với kho của cuộn đã chốt cho dòng tôn -> toàn bộ
        // request (kể cả Sales Order) phải rollback, không âm thầm bỏ qua Delivery Note.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        Warehouse::factory()->create();
        $otherWarehouse = Warehouse::factory()->create();
        $coil = InventorySource::factory()->create([
            'product_id' => $product->id,
            'warehouse_id' => $otherWarehouse->id,
            'remaining_length' => 50,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 30,
                    'selling_price' => 25000,
                    'sources' => [['inventory_source_id' => $coil->id, 'quantity' => 30]],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('sales_orders', 0);
    }

    public function test_editing_a_sales_order_with_an_auto_generated_delivery_note_is_blocked(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        Warehouse::factory()->create();

        $create = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 25000],
            ],
        ]);
        $id = $create->json('id');
        $this->assertDatabaseCount('delivery_notes', 1);

        $update = $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}", [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 20, 'selling_price' => 25000],
            ],
        ]);

        $update->assertStatus(409);
    }

    public function test_whole_coil_kg_sale_line_is_excluded_from_the_auto_generated_delivery_note(): void
    {
        // tasks_addition/phase07/task_28.md: quantity của dòng này là KG trong khi nguồn/cuộn lưu theo
        // MÉT — không cùng đơn vị nên không tự đối chiếu được, bỏ qua dòng này (không tạo Delivery Note).
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $meter = Unit::factory()->create();
        $kg = Unit::factory()->create();
        $product = Product::factory()->create([
            'product_type' => 'ton',
            'unit_id' => $kg->id,
            'purchase_unit_id' => $kg->id,
            'sale_unit_id' => $meter->id,
        ]);
        $coil = InventorySource::factory()->create([
            'product_id' => $product->id,
            'original_length' => 100,
            'original_weight' => 500,
            'remaining_length' => 100,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $kg->id,
                    'quantity' => 500,
                    'selling_price' => 22000,
                    'sources' => [['inventory_source_id' => $coil->id, 'quantity' => 100]],
                ],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('delivery_notes', 0);
    }
}
