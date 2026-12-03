<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// "Thanh toán ngay khi lập đơn" — cho phép tạo Customer Payment + phân bổ trong cùng request với Sales Order.
class SalesOrderQuickPaymentTest extends TestCase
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

    private function payloadWithTotal(float $sellingPrice, float $quantity = 1): array
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        return [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => $quantity, 'selling_price' => $sellingPrice],
            ],
        ];
    }

    public function test_paying_the_exact_total_creates_a_customer_payment_fully_allocated(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->payloadWithTotal(100000);
        $payload['payment'] = ['amount' => 100000, 'method' => 'Tiền mặt'];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $orderId = $response->json('id');
        $this->assertDatabaseCount('customer_payments', 1);
        $payment = CustomerPayment::first();
        $this->assertSame('100000.00', $payment->amount);
        $this->assertSame($payload['customer_id'], $payment->customer_id);
        $this->assertSame('Tiền mặt', $payment->method);
        $this->assertDatabaseHas('customer_payment_allocations', [
            'customer_payment_id' => $payment->id,
            'sales_order_id' => $orderId,
            'amount' => '100000.00',
        ]);
    }

    public function test_overpayment_is_clamped_to_order_total_and_does_not_create_a_credit_balance(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->payloadWithTotal(100000);
        // Khách đưa dư 50.000 — hệ thống chỉ ghi nhận đúng tổng hóa đơn, phần dư không lưu vào hệ thống.
        $payload['payment'] = ['amount' => 150000];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $payment = CustomerPayment::first();
        $this->assertSame('100000.00', $payment->amount);
    }

    public function test_partial_payment_deposit_records_only_the_given_amount(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->payloadWithTotal(100000);
        // "Đặt cọc" chỉ là thanh toán một phần — dùng chung field payment.amount.
        $payload['payment'] = ['amount' => 30000];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $payment = CustomerPayment::first();
        $this->assertSame('30000.00', $payment->amount);
    }

    public function test_omitting_payment_means_pay_later_and_creates_no_payment_record(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->payloadWithTotal(100000);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $this->assertDatabaseCount('customer_payments', 0);
    }

    public function test_zero_payment_amount_is_treated_as_pay_later(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $payload = $this->payloadWithTotal(100000);
        $payload['payment'] = ['amount' => 0];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $this->assertDatabaseCount('customer_payments', 0);
    }

    public function test_quick_payment_uses_discount_adjusted_line_total(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $payload = [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 10, 'selling_price' => 10000, 'discount' => 5000],
            ],
            // Tổng dòng = 10 * 10000 - 5000 = 95000.
            'payment' => ['amount' => 95000],
        ];

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', $payload);

        $response->assertCreated();
        $payment = CustomerPayment::first();
        $this->assertSame('95000.00', $payment->amount);
    }
}
