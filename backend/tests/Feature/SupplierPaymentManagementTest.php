<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPaymentManagementTest extends TestCase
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

    private function createPoWithEstimatedTotal(Supplier $supplier, float $total, string $status = 'ordered'): PurchaseOrder
    {
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $po = PurchaseOrder::factory()->create(['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'status' => $status]);
        $po->items()->create([
            'product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 1, 'ordered_price' => $total,
        ]);

        return $po;
    }

    private function createReceiving(Supplier $supplier, float $total, float $prepaid = 0, ?string $receivedDate = null): PurchaseReceiving
    {
        return PurchaseReceiving::factory()->create([
            'supplier_id' => $supplier->id,
            'total_amount' => $total,
            'prepaid_amount' => $prepaid,
            'received_date' => $receivedDate ?? '2026-10-01',
        ]);
    }

    public function test_guest_cannot_access_supplier_payments(): void
    {
        $response = $this->getJson('/api/supplier-payments');

        $response->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_supplier_payment(): void
    {
        $user = User::factory()->create();
        $supplier = Supplier::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 30,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertForbidden();
    }

    public function test_payment_without_allocations_is_fully_unallocated_when_no_debt_exists(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 100,
            'payment_date' => '2026-10-10',
            'method' => 'cash',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('code', fn (string $code) => str_starts_with($code, 'SP-'));
        $this->assertCount(0, $response->json('allocations'));
        $response->assertJsonPath('unallocated_amount', '100.00');
    }

    public function test_payment_can_be_manually_allocated_as_a_deposit_against_a_purchase_order(): void
    {
        // overview §45.1: đặt cọc theo PO trước khi nhận hàng.
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $po = $this->createPoWithEstimatedTotal($supplier, 100);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 20,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['purchase_order_id' => $po->id, 'amount' => 20],
            ],
        ]);

        $response->assertCreated();
        $this->assertCount(1, $response->json('allocations'));
        $response->assertJsonPath('allocations.0.purchase_order_id', $po->id);
        $response->assertJsonPath('allocations.0.purchase_receiving_id', null);
        $response->assertJsonPath('allocations.0.amount', '20.00');
        $response->assertJsonPath('unallocated_amount', '0.00');
    }

    public function test_deposit_cannot_exceed_the_purchase_orders_estimated_total(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $po = $this->createPoWithEstimatedTotal($supplier, 50);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 100,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['purchase_order_id' => $po->id, 'amount' => 80],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_payment_can_be_manually_allocated_to_a_specific_receiving(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $receiving = $this->createReceiving($supplier, 100, 0);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 60,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['purchase_receiving_id' => $receiving->id, 'amount' => 60],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('allocations.0.purchase_receiving_id', $receiving->id);
        $response->assertJsonPath('allocations.0.amount', '60.00');
    }

    public function test_allocation_to_receiving_accounts_for_the_legacy_prepaid_amount(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        // Đã trả trước 70 lúc nhận hàng (Task 10) -> chỉ còn nợ 30.
        $receiving = $this->createReceiving($supplier, 100, 70);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['purchase_receiving_id' => $receiving->id, 'amount' => 40],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_unallocated_remainder_auto_allocates_to_oldest_receiving_debt_first(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $older = $this->createReceiving($supplier, 40, 0, '2026-09-01');
        $newer = $this->createReceiving($supplier, 40, 0, '2026-10-01');

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertCreated();
        $allocations = collect($response->json('allocations'))->keyBy('purchase_receiving_id');
        $this->assertSame('40.00', $allocations[$older->id]['amount']);
        $this->assertSame('10.00', $allocations[$newer->id]['amount']);
    }

    public function test_auto_allocation_never_targets_a_purchase_order_deposit(): void
    {
        // Đặt cọc theo PO luôn phải là lựa chọn thủ công — phần dư không tự động chảy vào PO dù PO có "nợ" ước tính.
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $this->createPoWithEstimatedTotal($supplier, 1000);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 100,
            'payment_date' => '2026-10-10',
        ]);

        $response->assertCreated();
        $this->assertCount(0, $response->json('allocations'));
        $response->assertJsonPath('unallocated_amount', '100.00');
    }

    public function test_sum_of_manual_allocations_cannot_exceed_payment_amount(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $r1 = $this->createReceiving($supplier, 100);
        $r2 = $this->createReceiving($supplier, 100);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['purchase_receiving_id' => $r1->id, 'amount' => 30],
                ['purchase_receiving_id' => $r2->id, 'amount' => 30],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_cannot_allocate_to_a_receiving_belonging_to_a_different_supplier(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $otherSupplier = Supplier::factory()->create();
        $otherReceiving = $this->createReceiving($otherSupplier, 100);

        $response = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [
                ['purchase_receiving_id' => $otherReceiving->id, 'amount' => 50],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('allocations');
    }

    public function test_allocation_line_requires_exactly_one_of_purchase_order_or_receiving(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $po = $this->createPoWithEstimatedTotal($supplier, 100);
        $receiving = $this->createReceiving($supplier, 100);

        $neitherResponse = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [['amount' => 50]],
        ]);
        $neitherResponse->assertUnprocessable();

        $bothResponse = $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [[
                'purchase_order_id' => $po->id,
                'purchase_receiving_id' => $receiving->id,
                'amount' => 50,
            ]],
        ]);
        $bothResponse->assertUnprocessable();
    }

    public function test_payable_summary_combines_legacy_prepaid_amount_and_new_ledger_payments(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $this->createReceiving($supplier, 100, 30); // 30 trả trước lúc nhận hàng (Task 10).

        $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 20,
            'payment_date' => '2026-10-10',
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson("/api/supplier-payments/summary?supplier_id={$supplier->id}");

        $response->assertOk();
        $response->assertJsonPath('total_payable', '100.00');
        $response->assertJsonPath('total_paid', '50.00');
        $response->assertJsonPath('remaining_payable', '50.00');
    }

    public function test_supplier_receivings_endpoint_lists_remaining_debt_oldest_first(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $older = $this->createReceiving($supplier, 40, 0, '2026-09-01');
        $newer = $this->createReceiving($supplier, 60, 10, '2026-10-01');

        $response = $this->actingAs($admin)->getJson("/api/supplier-payments/receivings?supplier_id={$supplier->id}");

        $response->assertOk();
        $data = $response->json();
        $this->assertSame($older->id, $data[0]['id']);
        $this->assertSame('40.00', $data[0]['remaining_amount']);
        $this->assertSame($newer->id, $data[1]['id']);
        $this->assertSame('50.00', $data[1]['remaining_amount']);
    }

    public function test_supplier_purchase_orders_endpoint_lists_estimated_total_and_deposited_amount(): void
    {
        $admin = $this->userWithPermissions(['manage-supplier-payments']);
        $supplier = Supplier::factory()->create();
        $po = $this->createPoWithEstimatedTotal($supplier, 200);
        $cancelledPo = $this->createPoWithEstimatedTotal($supplier, 500, 'cancelled');

        $this->actingAs($admin)->postJson('/api/supplier-payments', [
            'supplier_id' => $supplier->id,
            'amount' => 50,
            'payment_date' => '2026-10-10',
            'allocations' => [['purchase_order_id' => $po->id, 'amount' => 50]],
        ])->assertCreated();

        $response = $this->actingAs($admin)->getJson("/api/supplier-payments/purchase-orders?supplier_id={$supplier->id}");

        $response->assertOk();
        $data = collect($response->json());
        $this->assertFalse($data->pluck('id')->contains($cancelledPo->id));
        $row = $data->firstWhere('id', $po->id);
        $this->assertSame('200.00', $row['estimated_total']);
        $this->assertSame('50.00', $row['deposited_amount']);
        $this->assertSame('150.00', $row['remaining_estimate']);
    }
}
