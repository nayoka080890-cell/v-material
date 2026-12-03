<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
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

    public function test_updating_a_sales_order_records_an_audit_log_with_who_what_before_after_and_reason(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        $create = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 120000]],
        ]);
        $id = $create->json('id');

        $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}", [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 125000]],
            'reason' => 'Customer negotiated',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'SalesOrder',
            'auditable_id' => $id,
            'action' => 'updated',
            'reason' => 'Customer negotiated',
            'user_id' => $admin->id,
        ]);

        $log = AuditLog::where('auditable_id', $id)->where('action', 'updated')->first();
        $this->assertSame('120000.00', $log->old_values['items'][0]['selling_price']);
        $this->assertSame('125000.00', $log->new_values['items'][0]['selling_price']);
    }

    public function test_cancelling_a_sales_order_records_an_audit_log_with_optional_reason(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        $create = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 120000]],
        ]);
        $id = $create->json('id');

        $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}/cancel", [
            'reason' => 'Khách đổi ý',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'SalesOrder',
            'auditable_id' => $id,
            'action' => 'cancelled',
            'reason' => 'Khách đổi ý',
        ]);
    }

    public function test_cancelling_a_sales_order_without_a_reason_still_records_the_audit_log(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'selling_price' => 100]);

        $this->actingAs($admin)->patchJson("/api/sales-orders/{$so->id}/cancel")->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'SalesOrder',
            'auditable_id' => $so->id,
            'action' => 'cancelled',
            'reason' => null,
        ]);
    }

    public function test_updating_a_purchase_order_records_an_audit_log(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        $create = $this->actingAs($admin)->postJson('/api/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'ordered_price' => 20000]],
        ]);
        $id = $create->json('id');

        $this->actingAs($admin)->patchJson("/api/purchase-orders/{$id}", [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 15, 'ordered_price' => 20000]],
            'reason' => 'Nhà cung cấp điều chỉnh số lượng',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'PurchaseOrder',
            'auditable_id' => $id,
            'action' => 'updated',
            'reason' => 'Nhà cung cấp điều chỉnh số lượng',
        ]);
    }

    public function test_cancelling_a_purchase_order_records_an_audit_log(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-orders']);
        $po = PurchaseOrder::factory()->create();

        $this->actingAs($admin)->patchJson("/api/purchase-orders/{$po->id}/cancel", [
            'reason' => 'Nhà cung cấp hết hàng',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'PurchaseOrder',
            'auditable_id' => $po->id,
            'action' => 'cancelled',
            'reason' => 'Nhà cung cấp hết hàng',
        ]);
    }

    public function test_confirming_a_delivery_note_records_an_audit_log(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        InventoryStock::factory()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50]);

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 30, 'selling_price' => 1000]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);
        $id = $create->json('id');

        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/confirm")->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'DeliveryNote',
            'auditable_id' => $id,
            'action' => 'confirmed',
        ]);
    }

    public function test_cancelling_a_delivery_note_records_an_audit_log(): void
    {
        $admin = $this->userWithPermissions(['manage-delivery-notes']);
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();

        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $soItem = $so->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 30, 'selling_price' => 1000]);

        $create = $this->actingAs($admin)->postJson('/api/delivery-notes', [
            'sales_order_id' => $so->id,
            'warehouse_id' => $warehouse->id,
            'delivered_date' => '2026-10-10',
            'items' => [['sales_order_item_id' => $soItem->id, 'quantity' => 30]],
        ]);
        $id = $create->json('id');

        $this->actingAs($admin)->patchJson("/api/delivery-notes/{$id}/cancel", ['reason' => 'Khách hủy đơn'])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'DeliveryNote',
            'auditable_id' => $id,
            'action' => 'cancelled',
            'reason' => 'Khách hủy đơn',
        ]);
    }
}
