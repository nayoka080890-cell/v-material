<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOrderIssueInfoTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['name' => 'manage-sales-orders'])->id);

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_issue_info_includes_previous_debt_and_remaining_balance(): void
    {
        $admin = $this->admin();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        // Order 1: total 1,000,000 — pays 400,000 now, leaving 600,000 as "nợ cũ" for order 2.
        $order1 = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 100000],
            ],
            'payment' => ['amount' => 400000],
            'deliver_later' => true,
        ])->json();

        // Order 2: total 500,000 — pays 300,000 now.
        $order2 = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'selling_price' => 100000],
            ],
            'payment' => ['amount' => 300000],
            'deliver_later' => true,
        ])->json();

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/{$order2['id']}/issue-info");

        $response->assertOk();
        $response->assertJson([
            'order_total' => '500000.00',
            'previous_debt' => '600000.00',
            'grand_total' => '1100000.00',
            'paid_amount' => '300000.00',
            'remaining_balance' => '800000.00',
        ]);
        $this->assertSame($order2['id'], $response->json('sales_order.id'));
        $this->assertNotEmpty($response->json('sales_order.items'));
    }

    public function test_cancelled_orders_are_excluded_from_previous_debt(): void
    {
        $admin = $this->admin();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        $order1 = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 100000],
            ],
            'deliver_later' => true,
        ])->json();
        $this->actingAs($admin)->patchJson("/api/sales-orders/{$order1['id']}/cancel");

        $order2 = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 5, 'selling_price' => 100000],
            ],
            'deliver_later' => true,
        ])->json();

        $response = $this->actingAs($admin)->getJson("/api/sales-orders/{$order2['id']}/issue-info");

        $response->assertOk();
        $response->assertJson([
            'previous_debt' => '0.00',
            'grand_total' => '500000.00',
        ]);
    }
}
