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

class SalesOrderSourceAllocationTest extends TestCase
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

    public function test_guest_cannot_access_source_allocation(): void
    {
        $response = $this->getJson('/api/sales-orders/source-allocation?product_id=1&quantity=10');

        $response->assertUnauthorized();
    }

    public function test_source_allocation_requires_a_ton_product(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'standard']);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/source-allocation?product_id={$product->id}&quantity=10"
        );

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('product_id');
    }

    public function test_suggests_single_smallest_sufficient_source_when_one_coil_covers_the_need(): void
    {
        // Task 17 example: C001=70, C002=40, C003=100, cần 80m -> chỉ C003 là đủ một mình -> dùng riêng C003.
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'ton']);
        $c001 = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C001', 'remaining_length' => 70]);
        $c002 = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C002', 'remaining_length' => 40]);
        $c003 = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C003', 'remaining_length' => 100]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/source-allocation?product_id={$product->id}&quantity=80"
        );

        $response->assertOk();
        $response->assertJsonPath('shortage', '0.000');
        $allocations = $response->json('allocations');
        $this->assertCount(1, $allocations);
        $this->assertSame($c003->id, $allocations[0]['inventory_source_id']);
        $this->assertSame('80.000', $allocations[0]['allocated_quantity']);
        // Vẫn trả về toàn bộ cuộn còn hàng để nhân viên tự chọn khác nếu muốn.
        $this->assertCount(3, $response->json('candidates'));
    }

    public function test_suggests_the_exact_matching_source_from_the_spec_example(): void
    {
        // overview §24: C001=100, C002=20, C003=50, cần 20m -> gợi ý C002 (khớp chính xác).
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'ton']);
        InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C001', 'remaining_length' => 100]);
        $c002 = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C002', 'remaining_length' => 20]);
        InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C003', 'remaining_length' => 50]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/source-allocation?product_id={$product->id}&quantity=20"
        );

        $response->assertOk();
        $allocations = $response->json('allocations');
        $this->assertCount(1, $allocations);
        $this->assertSame($c002->id, $allocations[0]['inventory_source_id']);
        $this->assertSame('20.000', $allocations[0]['allocated_quantity']);
    }

    public function test_combines_multiple_coils_largest_first_when_no_single_coil_is_sufficient(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'ton']);
        $big = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'BIG', 'remaining_length' => 30]);
        $small = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'SMALL', 'remaining_length' => 20]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/source-allocation?product_id={$product->id}&quantity=45"
        );

        $response->assertOk();
        $response->assertJsonPath('shortage', '0.000');
        $allocations = $response->json('allocations');
        $this->assertCount(2, $allocations);
        $this->assertSame($big->id, $allocations[0]['inventory_source_id']);
        $this->assertSame('30.000', $allocations[0]['allocated_quantity']);
        $this->assertSame($small->id, $allocations[1]['inventory_source_id']);
        $this->assertSame('15.000', $allocations[1]['allocated_quantity']);
    }

    public function test_reports_shortage_when_total_remaining_across_coils_is_insufficient(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $product = Product::factory()->create(['product_type' => 'ton']);
        InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 30]);
        InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 20]);

        $response = $this->actingAs($admin)->getJson(
            "/api/sales-orders/source-allocation?product_id={$product->id}&quantity=100"
        );

        $response->assertOk();
        $response->assertJsonPath('shortage', '50.000');
        $allocated = collect($response->json('allocations'))->sum('allocated_quantity');
        $this->assertEquals(50, $allocated);
    }

    public function test_creating_a_sales_order_with_ton_product_requires_sources(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 80, 'selling_price' => 25000],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_creating_a_sales_order_with_ton_product_and_valid_source_succeeds_without_touching_stock(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $c001 = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 70]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 60,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $c001->id, 'quantity' => 60],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('sales_order_item_sources', 1);
        // BR-004: Sales Order không trừ kho — remaining_length của cuộn phải giữ nguyên.
        $this->assertSame('70.000', $c001->fresh()->remaining_length);
    }

    // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.1/7.1 — select gộp "Sản phẩm + Cuộn" chỉ cho chọn đích
    // danh đúng 1 cuộn/lô mỗi dòng; không còn cơ chế hệ thống ghép nhiều cuộn vào 1 dòng nữa.
    public function test_creating_a_sales_order_fails_when_a_ton_line_has_more_than_one_source(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $c001 = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 70]);
        $c002 = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 40]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 100,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $c001->id, 'quantity' => 60],
                        ['inventory_source_id' => $c002->id, 'quantity' => 40],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 4 — tôn đã cắt (`product.length` = độ dài/tấm) chỉ bán
    // được theo tấm nguyên: số mét bán phải là bội số nguyên của độ dài/tấm.
    public function test_creating_a_sales_order_fails_when_cut_ton_quantity_is_not_a_multiple_of_sheet_length(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton', 'length' => 4]);
        $unit = Unit::factory()->create();
        $source = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 20]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 10,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $source->id, 'quantity' => 10],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_creating_a_sales_order_succeeds_when_cut_ton_quantity_is_a_multiple_of_sheet_length(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton', 'length' => 4]);
        $unit = Unit::factory()->create();
        $source = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 20]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 12,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $source->id, 'quantity' => 12],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('sales_order_item_sources', 1);
    }

    public function test_creating_a_sales_order_fails_when_source_total_does_not_match_item_quantity(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $source = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 70]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 100,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $source->id, 'quantity' => 60],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_creating_a_sales_order_fails_when_source_quantity_exceeds_remaining_length(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $source = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 30]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 50,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $source->id, 'quantity' => 50],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_creating_a_sales_order_fails_when_a_non_ton_product_includes_sources(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'standard']);
        $unit = Unit::factory()->create();
        $source = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 30]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 10,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $source->id, 'quantity' => 10],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_creating_a_sales_order_fails_when_source_belongs_to_a_different_product(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $otherProduct = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $foreignSource = InventorySource::factory()->create(['product_id' => $otherProduct->id, 'remaining_length' => 50]);

        $response = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 50,
                    'selling_price' => 25000,
                    'sources' => [
                        ['inventory_source_id' => $foreignSource->id, 'quantity' => 50],
                    ],
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('items');
    }

    public function test_updating_a_sales_order_replaces_its_sources(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $source1 = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 50]);
        $source2 = InventorySource::factory()->create(['product_id' => $product->id, 'remaining_length' => 50]);

        $create = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            // Một đơn đã có Delivery Note (kể cả tự động tạo) không thể xóa/thay thế lại dòng hàng
            // (delivery_note_items.sales_order_item_id dùng restrictOnDelete) — tick "Giao hàng sau" để
            // bài test này vẫn kiểm tra đúng việc thay nguồn (sources) khi sửa đơn, không liên quan Delivery Note.
            'deliver_later' => true,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 30,
                    'selling_price' => 25000,
                    'sources' => [['inventory_source_id' => $source1->id, 'quantity' => 30]],
                ],
            ],
        ]);
        $id = $create->json('id');
        $this->assertDatabaseCount('sales_order_item_sources', 1);

        $update = $this->actingAs($admin)->patchJson("/api/sales-orders/{$id}", [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 50,
                    'selling_price' => 25000,
                    'sources' => [['inventory_source_id' => $source2->id, 'quantity' => 50]],
                ],
            ],
        ]);

        $update->assertOk();
        $this->assertDatabaseCount('sales_order_item_sources', 1);
        $this->assertDatabaseHas('sales_order_item_sources', [
            'inventory_source_id' => $source2->id,
            'quantity' => 50,
        ]);
    }

    public function test_show_includes_sources_with_their_inventory_source(): void
    {
        $admin = $this->userWithPermissions(['manage-sales-orders']);
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_type' => 'ton']);
        $unit = Unit::factory()->create();
        $source = InventorySource::factory()->create(['product_id' => $product->id, 'code' => 'C777', 'remaining_length' => 50]);

        $create = $this->actingAs($admin)->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 50,
                    'selling_price' => 25000,
                    'sources' => [['inventory_source_id' => $source->id, 'quantity' => 50]],
                ],
            ],
        ]);
        $id = $create->json('id');

        $show = $this->actingAs($admin)->getJson("/api/sales-orders/{$id}");

        $show->assertOk();
        $show->assertJsonPath('items.0.sources.0.inventory_source.code', 'C777');
    }
}
