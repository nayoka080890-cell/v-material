<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventorySource;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// tasks_addition/phase07/task_28.md — Kiểu 1: bán nguyên cuộn tôn chưa cắt, tính theo kg.
class SalesOrderWholeCoilKgSaleTest extends TestCase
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

    private function makeTonProductWithUnits(): array
    {
        $meter = Unit::factory()->create(['name' => 'Mét', 'symbol' => 'm']);
        $kg = Unit::factory()->create(['name' => 'Kilôgam', 'symbol' => 'kg']);
        $product = Product::factory()->create([
            'product_type' => 'ton',
            'unit_id' => $kg->id,
            'purchase_unit_id' => $kg->id,
            'sale_unit_id' => $meter->id,
        ]);

        return [$product, $meter, $kg];
    }

    public function test_can_sell_whole_coil_by_kg(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        [$product, , $kg] = $this->makeTonProductWithUnits();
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
                    'quantity' => 500, // estimated weight của nguyên cuộn
                    'selling_price' => 22000,
                    'sources' => [
                        ['inventory_source_id' => $coil->id, 'quantity' => 100],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('sales_order_item_sources', 1);
        // BR-004: Sales Order không trừ kho — cuộn vẫn còn nguyên 100m cho tới khi Delivery Note xác nhận.
        $this->assertSame('100.000', $coil->fresh()->remaining_length);
    }

    public function test_cannot_sell_partial_coil_by_kg(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        [$product, , $kg] = $this->makeTonProductWithUnits();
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
                    'quantity' => 250,
                    'selling_price' => 22000,
                    'sources' => [
                        // Chỉ chọn 50/100m -> không được phép khi bán theo kg (phải bán trọn cuộn).
                        ['inventory_source_id' => $coil->id, 'quantity' => 50],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_cannot_select_multiple_coils_when_selling_by_kg(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        [$product, , $kg] = $this->makeTonProductWithUnits();
        $coilA = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 50]);
        $coilB = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 50]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $kg->id,
                    'quantity' => 500,
                    'selling_price' => 22000,
                    'sources' => [
                        ['inventory_source_id' => $coilA->id, 'quantity' => 50],
                        ['inventory_source_id' => $coilB->id, 'quantity' => 50],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_selling_by_meter_still_works_for_the_same_ton_product(): void
    {
        // Regression: cùng 1 Product vẫn bán được theo mét bình thường (unit_id = sale_unit_id).
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        [$product, $meter] = $this->makeTonProductWithUnits();
        $coil = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 100]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $meter->id,
                    'quantity' => 30,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $coil->id, 'quantity' => 30],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
    }
}
