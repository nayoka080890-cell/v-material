<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPaymentManagementTest extends TestCase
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

    public function test_guest_cannot_access_customer_payments(): void
    {
        $response = $this->getJson('/api/customer-payments');

        $response->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_customer_payment(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 30,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertForbidden();
    }

    public function test_user_with_permission_can_create_a_customer_payment(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 30000,
            'payment_date' => '2026-10-10',
            'method' => 'cash',
            'notes' => 'Trả trước một phần',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'CP-'));
        $response->assertJsonPath('amount', '30000.00');
        $this->assertDatabaseCount('customer_payments', 1);
    }

    public function test_amount_must_be_greater_than_zero(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 0,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('amount');
    }

    public function test_customer_payment_requires_customer_amount_and_date(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);

        $response = $this->actingAs($admin)->postJson('/api/customer-payments', []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['customer_id', 'amount', 'payment_date']);
    }

    public function test_user_with_permission_can_list_and_filter_by_customer(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customerA = Customer::factory()->create();
        CustomerPayment::factory()->create(['customer_id' => $customerA->id]);
        CustomerPayment::factory()->create();

        $this->actingAs($admin)->getJson('/api/customer-payments')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)
            ->getJson("/api/customer-payments?customer_id={$customerA->id}")
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_partial_payment_leaves_a_remaining_receivable(): void
    {
        // Task 19 example: Order = 100, Customer pays = 30 -> Receivable = 70.
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $this->createSalesOrderWithTotal($customer, 100);

        $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 30,
            'payment_date' => '2026-10-10',
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson("/api/customer-payments/summary?customer_id={$customer->id}");

        $response->assertOk();
        $response->assertJsonPath('total_receivable', '100.00');
        $response->assertJsonPath('total_paid', '30.00');
        $response->assertJsonPath('remaining_receivable', '70.00');
    }

    public function test_multiple_payments_can_fully_settle_the_receivable(): void
    {
        // overview §42: Payment 1=30, Payment 2=20, Payment 3=50 -> Tổng=100.
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $this->createSalesOrderWithTotal($customer, 100);

        foreach ([30, 20, 50] as $amount) {
            $this->actingAs($admin)->postJson('/api/customer-payments', [
                'customer_id' => $customer->id,
                'amount' => $amount,
                'payment_date' => '2026-10-10',
            ])->assertCreated();
        }

        $response = $this->actingAs($admin)->getJson("/api/customer-payments/summary?customer_id={$customer->id}");

        $response->assertOk();
        $response->assertJsonPath('total_paid', '100.00');
        $response->assertJsonPath('remaining_receivable', '0.00');
    }

    public function test_cancelled_sales_orders_do_not_count_towards_receivable(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $this->createSalesOrderWithTotal($customer, 100);
        $this->createSalesOrderWithTotal($customer, 500, 'cancelled');

        $response = $this->actingAs($admin)->getJson("/api/customer-payments/summary?customer_id={$customer->id}");

        $response->assertOk();
        $response->assertJsonPath('total_receivable', '100.00');
    }

    public function test_discount_reduces_the_receivable(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $so = SalesOrder::factory()->create(['customer_id' => $customer->id]);
        $so->items()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'quantity' => 10,
            'selling_price' => 20,
            'discount' => 15,
        ]);

        $response = $this->actingAs($admin)->getJson("/api/customer-payments/summary?customer_id={$customer->id}");

        $response->assertOk();
        // 10 x 20 - 15 = 185.
        $response->assertJsonPath('total_receivable', '185.00');
    }

    public function test_overpayment_results_in_a_negative_remaining_receivable(): void
    {
        $admin = $this->userWithPermissions(['manage-customer-payments']);
        $customer = Customer::factory()->create();
        $this->createSalesOrderWithTotal($customer, 50);

        $this->actingAs($admin)->postJson('/api/customer-payments', [
            'customer_id' => $customer->id,
            'amount' => 80,
            'payment_date' => '2026-10-10',
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson("/api/customer-payments/summary?customer_id={$customer->id}");

        $response->assertOk();
        $response->assertJsonPath('remaining_receivable', '-30.00');
    }
}
