<?php

namespace Tests\Feature;

use App\Models\CustomerPayment;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\InventorySource;
use App\Models\InventoryStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SupplierPayment;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $names): User
    {
        $role = Role::factory()->create();
        $role->permissions()->attach(collect($names)->map(fn ($name) => Permission::factory()->create(['name' => $name])->id));

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_dashboard_sections_require_their_respective_permissions(): void
    {
        $user = User::factory()->create();
        foreach (['revenue', 'sales', 'purchases', 'inventory', 'receivables', 'payables'] as $section) {
            $this->getJson("/api/dashboard/{$section}")->assertUnauthorized();
            $this->actingAs($user)->getJson("/api/dashboard/{$section}")->assertForbidden();
            auth()->forgetGuards();
        }
    }

    public function test_order_counts_and_open_purchases_use_the_requested_rules(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 15)->startOfDay());
        $user = $this->userWithPermissions(['manage-sales-orders', 'manage-purchase-orders']);
        SalesOrder::factory()->create(['status' => 'pending', 'created_at' => '2026-10-01 00:00:00']);
        SalesOrder::factory()->create(['status' => 'cancelled', 'created_at' => '2026-10-02 00:00:00']);
        SalesOrder::factory()->create(['status' => 'pending', 'created_at' => '2026-09-30 23:59:59']);
        PurchaseOrder::factory()->create(['status' => 'ordered', 'created_at' => '2026-10-01 00:00:00']);
        PurchaseOrder::factory()->create(['status' => 'partially_received', 'created_at' => '2026-09-01 00:00:00']);
        PurchaseOrder::factory()->create(['status' => 'received', 'created_at' => '2026-10-02 00:00:00']);
        PurchaseOrder::factory()->create(['status' => 'cancelled', 'created_at' => '2026-10-03 00:00:00']);

        $this->actingAs($user)->getJson('/api/dashboard/sales')->assertOk()->assertJsonPath('count', 1);
        $this->actingAs($user)->getJson('/api/dashboard/purchases')
            ->assertOk()->assertJsonPath('count', 2)->assertJsonCount(2, 'orders');
    }

    public function test_inventory_alerts_include_unstocked_and_empty_coil_products_but_not_available_products(): void
    {
        $user = $this->userWithPermissions(['view-inventory']);
        $empty = Product::factory()->create(['name' => 'A empty']);
        $coil = Product::factory()->create(['name' => 'B coil', 'product_type' => 'ton']);
        $available = Product::factory()->create(['name' => 'C available']);
        $stockedCoil = Product::factory()->create(['name' => 'D stocked coil', 'product_type' => 'ton']);
        InventoryStock::factory()->create(['product_id' => $available->id, 'quantity' => 5]);
        InventorySource::factory()->create(['product_id' => $coil->id, 'purchase_receiving_item_id' => null, 'remaining_length' => 0]);
        InventorySource::factory()->create(['product_id' => $stockedCoil->id, 'purchase_receiving_item_id' => null, 'remaining_length' => 5]);

        $response = $this->actingAs($user)->getJson('/api/dashboard/inventory');
        $response->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id', $empty->id)
            ->assertJsonPath('1.id', $coil->id)
            ->assertJsonPath('1.unit', 'm');
    }

    public function test_debt_totals_match_existing_summary_calculations(): void
    {
        $user = $this->userWithPermissions(['manage-customer-payments', 'manage-supplier-payments']);
        $order = SalesOrder::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $order->items()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 2, 'selling_price' => 100, 'discount' => 20]);
        CustomerPayment::factory()->create(['customer_id' => $order->customer_id, 'amount' => 50]);
        $return = CustomerReturn::factory()->create(['customer_id' => $order->customer_id]);
        CustomerReturnItem::factory()->create(['customer_return_id' => $return->id, 'quantity' => 1, 'unit_price' => 10]);
        $receiving = PurchaseReceiving::factory()->create(['total_amount' => 200, 'prepaid_amount' => 30]);
        SupplierPayment::factory()->create(['supplier_id' => $receiving->supplier_id, 'amount' => 50]);

        $this->actingAs($user)->getJson('/api/dashboard/receivables')->assertOk()->assertJsonPath('total', '120.00');
        $this->actingAs($user)->getJson('/api/dashboard/payables')->assertOk()->assertJsonPath('total', '120.00');
        $this->getJson("/api/customer-payments/summary?customer_id={$order->customer_id}")
            ->assertJsonPath('remaining_receivable', '120.00');
        $this->getJson("/api/supplier-payments/summary?supplier_id={$receiving->supplier_id}")
            ->assertJsonPath('remaining_payable', '120.00');
    }
}
