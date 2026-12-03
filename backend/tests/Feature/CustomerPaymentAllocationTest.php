<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPaymentAllocationTest extends TestCase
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

    private function createSalesOrderWithTotal(Customer $customer, float $total, string $status = 'pending'): SalesOrder
    {
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $so = SalesOrder::factory()->create(['customer_id' => $customer->id, 'status' => $status]);
        $so->items()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'quantity' => 1,
            'selling_price' => $total,
            'discount' => 0,
        ]);

        return $so;
    }

    public function test_payment_can_be_manually_allocated_to_a_chosen_order(): void
    {
        // overview §43: Customer pays 50 -> Allocate: SO001 = 50.
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $so = $this->createSalesOrderWithTotal($customer, 100);

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['sales_order_id' => $so->id, 'amount' => 50],
            ],
        ]);

        $response->assertCreated();
        $this->assertCount(1, $response->json('allocations'));
        $response->assertJsonPath('allocations.0.sales_order_id', $so->id);
        $response->assertJsonPath('allocations.0.amount', '50.00');
        $response->assertJsonPath('allocated_amount', '50.00');
        $response->assertJsonPath('unallocated_amount', '0.00');
    }

    public function test_unallocated_remainder_auto_allocates_to_oldest_debt_first(): void
    {
        // BR-017: Unallocated payment uses oldest debt first.
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $older = $this->createSalesOrderWithTotal($customer, 40);
        sleep(1);
        $newer = $this->createSalesOrderWithTotal($customer, 40);

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertCreated();
        $allocations = collect($response->json('allocations'))->keyBy('sales_order_id');
        $this->assertSame('40.00', $allocations[$older->id]['amount']);
        $this->assertSame('10.00', $allocations[$newer->id]['amount']);
    }

    public function test_no_orders_selected_and_no_debt_leaves_payment_fully_unallocated(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 100,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertCreated();
        $this->assertCount(0, $response->json('allocations'));
        $response->assertJsonPath('unallocated_amount', '100.00');
    }

    public function test_manual_allocation_plus_remainder_auto_allocates_to_oldest_debt(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $older = $this->createSalesOrderWithTotal($customer, 30);
        sleep(1);
        $chosen = $this->createSalesOrderWithTotal($customer, 100);

        // Chọn tay 20 cho đơn mới hơn, phần còn lại (30) tự động chảy vào đơn cũ nhất còn nợ.
        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['sales_order_id' => $chosen->id, 'amount' => 20],
            ],
        ]);

        $response->assertCreated();
        $allocations = collect($response->json('allocations'))->keyBy('sales_order_id');
        $this->assertSame('30.00', $allocations[$older->id]['amount']);
        $this->assertSame('20.00', $allocations[$chosen->id]['amount']);
    }

    public function test_manual_allocation_cannot_exceed_the_orders_remaining_debt(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $so = $this->createSalesOrderWithTotal($customer, 30);

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['sales_order_id' => $so->id, 'amount' => 40],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_sum_of_manual_allocations_cannot_exceed_payment_amount(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $so1 = $this->createSalesOrderWithTotal($customer, 100);
        $so2 = $this->createSalesOrderWithTotal($customer, 100);

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['sales_order_id' => $so1->id, 'amount' => 30],
                ['sales_order_id' => $so2->id, 'amount' => 30],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_cannot_allocate_to_an_order_belonging_to_a_different_customer(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $otherCustomer = Customer::factory()->create();
        $otherSo = $this->createSalesOrderWithTotal($otherCustomer, 100);

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['sales_order_id' => $otherSo->id, 'amount' => 50],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_cannot_allocate_to_a_cancelled_order(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $so = $this->createSalesOrderWithTotal($customer, 100, 'cancelled');

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['sales_order_id' => $so->id, 'amount' => 50],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_second_payment_to_a_partially_allocated_order_only_fills_the_remaining_debt(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $so = $this->createSalesOrderWithTotal($customer, 100);

        $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 60,
            'payment_date' => '2026-10-10',
            'allocations' => [['sales_order_id' => $so->id, 'amount' => 60]],
        ])->assertCreated();

        // Thanh toán lần 2: order chỉ còn nợ 40, phần dư (nếu không có order khác) phải không bị phân bổ.
        $second = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 60,
            'payment_date' => '2026-10-11',
        ]);

        $second->assertCreated();
        $allocations = collect($second->json('allocations'))->keyBy('sales_order_id');
        $this->assertSame('40.00', $allocations[$so->id]['amount']);
        $second->assertJsonPath('unallocated_amount', '20.00');
    }

    public function test_customer_sales_orders_endpoint_lists_remaining_debt_oldest_first(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $older = $this->createSalesOrderWithTotal($customer, 40);
        sleep(1);
        $newer = $this->createSalesOrderWithTotal($customer, 60);

        $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 10,
            'payment_date' => '2026-10-10',
            'allocations' => [['sales_order_id' => $older->id, 'amount' => 10]],
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson("/api/customer-payments/sales-orders?customer_id={$customer->id}");

        $response->assertOk();
        $orders = $response->json();
        $this->assertSame($older->id, $orders[0]['id']);
        $this->assertSame('30.00', $orders[0]['remaining_amount']);
        $this->assertSame($newer->id, $orders[1]['id']);
        $this->assertSame('60.00', $orders[1]['remaining_amount']);
    }
}
