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

class DeliveryNoteManagementTest extends TestCase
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

    private function createStandardSalesOrder(int $quantity = 100): array
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'quantity' => $quantity,
            'selling_price' => 25000,
        ]);

        return compact('customer', 'product', 'unit', 'warehouse', 'so', 'soItem');
    }

    public function test_guest_cannot_access_delivery_notes(): void
    {
        $response = $this->getJson('/api/delivery-notes');

        $response->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_delivery_note(): void
    {
        $user = User::factory()->create();
        ['so' => $so, 'warehouse' => $warehouse, 'soItem' => $soItem] = $this->createStandardSalesOrder();

        $response = $this->actingAs($user)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);

        $response->assertForbidden();
    }

    public function test_deliverable_sales_orders_excludes_cancelled_orders(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $activeSo] = $this->createStandardSalesOrder();
        ['so' => $cancelledSo] = $this->createStandardSalesOrder();
        $cancelledSo->update(['status' => 'cancelled']);

        $response = $this->actingAs($admin)->getJson('/api/delivery-notes/sales-orders');

        $response->assertOk();
        $ids = collect($response->json())->pluck('id');
        $this->assertTrue($ids->contains($activeSo->id));
        $this->assertFalse($ids->contains($cancelledSo->id));
    }

    public function test_deliverable_sales_orders_excludes_orders_already_fully_delivered(): void
    {
        // Đơn đã có Delivery Note (chưa hủy) phủ đủ 100% số lượng từng dòng -> không còn gì để giao
        // thêm, không nên xuất hiện lại trong danh sách chọn tạo phiếu giao hàng mới.
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $fullyDeliveredSo, 'warehouse' => $warehouse1, 'soItem' => $fullyDeliveredItem] = $this->createStandardSalesOrder(50);
        ['so' => $partiallyDeliveredSo, 'warehouse' => $warehouse2, 'soItem' => $partiallyDeliveredItem] = $this->createStandardSalesOrder(50);
        ['so' => $notDeliveredSo] = $this->createStandardSalesOrder(50);

        $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $fullyDeliveredSo->id,
            'warehouse_id' => $warehouse1->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $fullyDeliveredItem->id, 'quantity' => 50]],
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $partiallyDeliveredSo->id,
            'warehouse_id' => $warehouse2->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $partiallyDeliveredItem->id, 'quantity' => 20]],
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson('/api/delivery-notes/sales-orders');

        $response->assertOk();
        $ids = collect($response->json())->pluck('id');
        $this->assertFalse($ids->contains($fullyDeliveredSo->id));
        $this->assertTrue($ids->contains($partiallyDeliveredSo->id));
        $this->assertTrue($ids->contains($notDeliveredSo->id));
    }

    public function test_sales_order_progress_reports_delivered_and_remaining_quantities(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);

        $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson("/api/delivery-notes/sales-orders/{$so->id}");

        $response->assertOk();
        $response->assertJsonPath('items.0.delivered_quantity', '30.000');
        $response->assertJsonPath('items.0.remaining_quantity', '70.000');
    }

    public function test_creating_a_delivery_note_does_not_change_inventory(): void
    {
        // overview §40: tạo Delivery Note chưa giảm tồn.
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'product' => $product, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);
        $stock = InventoryStock::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('status', 'pending');
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'DN-'));
        $this->assertSame('50.000', $stock->fresh()->quantity);
    }

    public function test_cannot_create_a_delivery_note_for_a_cancelled_sales_order(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);
        $so->update(['status' => 'cancelled']);

        $response = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);

        $response->assertStatus(409);
    }

    public function test_partial_deliveries_across_multiple_notes_cannot_exceed_ordered_quantity(): void
    {
        // overview §39/§41: SO001=100m -> DN001=30, DN002=20, DN003=50 hợp lệ (tổng=100); vượt quá thì báo lỗi.
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);

        foreach ([30, 20, 50] as $qty) {
            $this->actingAs($admin)->postJson('/api/delivery-notes', [
                'sales_order_id' => $so->id,
                'warehouse_id' => $warehouse->id,
                'delivered_date' => '2026-10-10',
                'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => $qty]],
            ])->assertCreated();
        }

        $overResponse = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 1]],
        ]);

        $overResponse->assertUnprocessable();
        $overResponse->assertJsonValidationErrors('items');
    }

    public function test_cancelled_delivery_notes_do_not_count_towards_delivered_quantity(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 100]],
        ]);
        $id = $create->json('id');
        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/cancel")->assertOk();

        // Toàn bộ 100m phải giao lại được vì phiếu trước đã bị hủy.
        $again = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 100]],
        ]);

        $again->assertCreated();
    }

    public function test_confirming_a_delivery_note_decreases_inventory_stock(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'product' => $product, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);
        $stock = InventoryStock::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50,
        ]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);
        $id = $create->json('id');

        $confirm = $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm");

        $confirm->assertOk();
        $confirm->assertJsonPath('status', 'confirmed');
        $this->assertSame('20.000', $stock->fresh()->quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => 'delivery',
            'reference_id' => $id,
            'quantity' => -30,
        ]);
    }

    public function test_confirming_fails_when_stock_is_insufficient(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'product' => $product, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);
        InventoryStock::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10,
        ]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);
        $id = $create->json('id');

        $confirm = $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm");

        $confirm->assertUnprocessable();
        $this->assertDatabaseHas('delivery_notes', ['id' => $id, 'status' => 'pending']);
    }

    public function test_cannot_confirm_a_delivery_note_twice(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'product' => $product, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);
        InventoryStock::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50,
        ]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);
        $id = $create->json('id');
        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm")->assertOk();

        $second = $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm");

        $second->assertStatus(409);
    }

    public function test_cannot_cancel_a_confirmed_delivery_note(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        ['so' => $so, 'warehouse' => $warehouse, 'product' => $product, 'soItem' => $soItem] = $this->createStandardSalesOrder(100);
        InventoryStock::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50,
        ]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);
        $id = $create->json('id');
        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm")->assertOk();

        $cancel = $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/cancel");

        $cancel->assertStatus(409);
    }

    public function test_ton_delivery_fails_when_committed_source_is_not_in_the_chosen_warehouse(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $warehouseA = Warehouse::factory()->create();
        $warehouseB = Warehouse::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 50, 'selling_price' => 30000,
        ]);
        // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md — nguồn (cuộn) đã CHỐT từ lúc lập Sales Order, Delivery Note
        // không còn nhận `sources` từ client nữa, luôn dùng đúng cuộn này.
        $coilInOtherWarehouse = InventorySource::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouseB->id, 'remaining_length' => 50,
        ]);
        $soItem->sources()->create(['inventory_source_id' => $coilInOtherWarehouse->id, 'quantity' => 50]);

        $response = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouseA->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 50]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_ton_delivery_fails_when_sales_order_item_has_no_committed_source(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 50, 'selling_price' => 30000,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 50]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_ton_delivery_fails_when_committed_source_no_longer_has_enough_remaining(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 50, 'selling_price' => 30000,
        ]);
        $coil = InventorySource::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'remaining_length' => 20,
        ]);
        $soItem->sources()->create(['inventory_source_id' => $coil->id, 'quantity' => 50]);

        // Cuộn đã bị tiêu hao bớt ở nơi khác kể từ lúc lập Sales Order — không còn đủ 50m như đã chốt.
        $response = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 50]],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_confirming_a_ton_delivery_decreases_the_coils_remaining_length(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 50, 'selling_price' => 30000,
        ]);

        $coil = InventorySource::factory()->create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'remaining_length' => 80,
        ]);
        $soItem->sources()->create(['inventory_source_id' => $coil->id, 'quantity' => 50]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 50]],
        ]);
        $create->assertCreated();
        $this->assertDatabaseHas('delivery_note_item_sources', [
            'inventory_source_id' => $coil->id,
            'quantity' => '50.000',
        ]);
        // Chưa xác nhận -> cuộn chưa bị trừ.
        $this->assertSame('80.000', $coil->fresh()->remaining_length);

        $id = $create->json('id');
        $confirm = $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm");

        $confirm->assertOk();
        $this->assertSame('30.000', $coil->fresh()->remaining_length);
    }
}

