<?php

namespace Tests\Feature;

use App\Models\InventorySource;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReceivingManagementTest extends TestCase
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

    /**
     * @return array{0: PurchaseOrder, 1: PurchaseOrderItem, 2: Product}
     */
    private function createPurchaseOrderWithItem(array $productAttributes, float $quantity): array
    {
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $unit = Unit::factory()->create();
        $product = Product::factory()->create($productAttributes);

        $purchaseOrder = PurchaseOrder::factory()->create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
        ]);
        $item = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchaseOrder->id,
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'quantity' => $quantity,
            'ordered_price' => 1000,
        ]);

        return [$purchaseOrder, $item, $product];
    }

    public function test_guest_cannot_access_purchase_receivings(): void
    {
        $this->getJson('/api/purchase-receivings')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_a_purchase_receiving(): void
    {
        $user = User::factory()->create();
        [$po, $item] = $this->createPurchaseOrderWithItem(['product_type' => 'standard'], 10);

        $response = $this->actingAs($user)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1200, 'received_quantity' => 10],
            ],
        ]);

        $response->assertForbidden();
    }

    public function test_standard_product_receiving_increases_stock_and_computes_amount(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'standard'], 10);

        $response = $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'prepaid_amount' => 3000,
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1200, 'received_quantity' => 10],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('total_amount', '12000.00');
        $response->assertJsonPath('remaining_amount', '9000.00');
        $response->assertJsonPath('payment_status', 'partial');

        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $po->warehouse_id,
            'quantity' => 10,
        ]);
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_ton_receiving_creates_one_inventory_source_per_coil_priced_by_kg(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'ton'], 6350);

        $response = $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                [
                    'purchase_order_item_id' => $item->id,
                    'actual_price' => 20000,
                    'coils' => [
                        ['original_length' => 1000, 'original_weight' => 3250],
                        ['original_length' => 900, 'original_weight' => 3100],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('total_amount', '127000000.00'); // 6350kg * 20000

        $this->assertDatabaseCount('inventory_sources', 2);
        $this->assertDatabaseHas('inventory_sources', [
            'product_id' => $product->id,
            'original_length' => 1000,
            'original_weight' => 3250,
            'remaining_length' => 1000,
            'purchase_price_per_kg' => 20000,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $po->warehouse_id,
            'quantity' => 6350,
        ]);
        $this->assertNotNull(InventorySource::first()->code);
    }

    public function test_sat_receiving_aggregates_bundles_into_cay_but_prices_by_kg(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'sat'], 60);

        $response = $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                [
                    'purchase_order_item_id' => $item->id,
                    'actual_price' => 18000,
                    'bundles' => [
                        ['bar_count' => 20, 'weight' => 220],
                        ['bar_count' => 20, 'weight' => 220],
                        ['bar_count' => 20, 'weight' => 220],
                    ],
                ],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('total_amount', '11880000.00'); // 660kg * 18000

        $this->assertDatabaseCount('purchase_receiving_bundles', 3);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $po->warehouse_id,
            'quantity' => 60,
        ]);
        $this->assertDatabaseCount('inventory_sources', 0);
    }

    public function test_van_receiving_prices_by_volume_but_keeps_sheet_inventory(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem([
            'product_type' => 'van',
            'length' => 1.22,
            'width' => 2.44,
            'thickness' => 0.018,
        ], 50);

        $response = $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 6500000, 'received_quantity' => 50],
            ],
        ]);

        $response->assertCreated();
        $volume = 1.22 * 2.44 * 0.018 * 50;
        $response->assertJsonPath('items.0.pricing_quantity', number_format($volume, 3, '.', ''));
        $this->assertDatabaseHas('inventory_stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $po->warehouse_id,
            'quantity' => 50,
        ]);
    }

    // Giá nhập/giá bán của Product (purchase_price/selling_price) không còn bắt buộc lúc tạo mới —
    // sau mỗi lần Nhận hàng, tự cập nhật lại theo đúng giá thực tế vừa trả (giá gần nhất, ghi đè kể
    // cả khi nhân viên đã từng tự chỉnh giá bán riêng).
    public function test_standard_receiving_updates_product_purchase_and_selling_price(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem([
            'product_type' => 'standard', 'purchase_price' => 0, 'selling_price' => 500000,
        ], 10);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1200, 'received_quantity' => 10],
            ],
        ])->assertCreated();

        $product->refresh();
        $this->assertSame('1200.00', $product->purchase_price);
        // Ghi đè cả giá bán đã tự chỉnh tay trước đó (500000) = giá nhập mới × 110%.
        $this->assertSame('1320.00', $product->selling_price);
    }

    public function test_ton_receiving_updates_product_price_using_average_weight_per_meter(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'ton', 'weight' => 99], 6350);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                [
                    'purchase_order_item_id' => $item->id,
                    'actual_price' => 20000,
                    'coils' => [
                        ['original_length' => 1000, 'original_weight' => 3250],
                        ['original_length' => 900, 'original_weight' => 3100],
                    ],
                ],
            ],
        ])->assertCreated();

        $product->refresh();
        $this->assertSame('66842.10', $product->purchase_price);
        $this->assertSame('73526.31', $product->selling_price);
    }

    public function test_sat_receiving_updates_product_price_using_average_weight_per_bar(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'sat', 'weight' => 99], 60);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                [
                    'purchase_order_item_id' => $item->id,
                    'actual_price' => 18000,
                    'bundles' => [
                        ['bar_count' => 10, 'weight' => 80],
                        ['bar_count' => 30, 'weight' => 360],
                        ['bar_count' => 20, 'weight' => 220],
                    ],
                ],
            ],
        ])->assertCreated();

        $product->refresh();
        $this->assertSame('198000.00', $product->purchase_price);
        $this->assertSame('217800.00', $product->selling_price);
    }

    public function test_receiving_rejects_missing_coil_or_bundle_measurements(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$tonOrder, $tonItem] = $this->createPurchaseOrderWithItem(['product_type' => 'ton'], 10);
        [$satOrder, $satItem] = $this->createPurchaseOrderWithItem(['product_type' => 'sat'], 10);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $tonOrder->id,
            'received_date' => '2026-09-22',
            'items' => [['purchase_order_item_id' => $tonItem->id, 'actual_price' => 10,
                'coils' => [['original_weight' => 10]]]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.coils.0.original_length');

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $satOrder->id,
            'received_date' => '2026-09-22',
            'items' => [['purchase_order_item_id' => $satItem->id, 'actual_price' => 10,
                'bundles' => [['bar_count' => 10]]]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.bundles.0.weight');
    }

    public function test_receiving_rejects_quantity_too_small_to_calculate_unit_price(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'ton'], 10);
        $oldPrice = $product->purchase_price;

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [['purchase_order_item_id' => $item->id, 'actual_price' => 10,
                'coils' => [['original_weight' => 10, 'original_length' => 0.0001]]]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('purchase_receivings', 0);
        $this->assertDatabaseCount('inventory_sources', 0);
        $this->assertSame($oldPrice, $product->fresh()->purchase_price);
    }

    public function test_van_receiving_does_not_overwrite_product_price(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem([
            'product_type' => 'van', 'length' => 1.22, 'width' => 2.44, 'thickness' => 0.018,
            'purchase_price' => 1000, 'selling_price' => 1500,
        ], 50);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 6500000, 'received_quantity' => 50],
            ],
        ])->assertCreated();

        $product->refresh();
        $this->assertSame('1000.00', $product->purchase_price);
        $this->assertSame('1500.00', $product->selling_price);
    }

    public function test_partial_receiving_keeps_po_partially_received_until_fully_received(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item] = $this->createPurchaseOrderWithItem(['product_type' => 'standard'], 200);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1000, 'received_quantity' => 100],
            ],
        ])->assertCreated();

        $this->assertSame('partially_received', $po->fresh()->status);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-23',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1000, 'received_quantity' => 100],
            ],
        ])->assertCreated();

        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_sat_receiving_uses_purchase_unit_weight_to_update_po_status(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item, $product] = $this->createPurchaseOrderWithItem(['product_type' => 'sat'], 300);
        $product->update([
            'unit_id' => $item->unit_id,
            'purchase_unit_id' => $item->unit_id,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                [
                    'purchase_order_item_id' => $item->id,
                    'actual_price' => 18000,
                    'bundles' => [
                        ['bar_count' => 30, 'weight' => 300],
                    ],
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('purchase_order.status', 'received')
            ->assertJsonPath('warnings', []);
        $this->assertSame('received', $po->fresh()->status);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-23',
            'items' => [
                [
                    'purchase_order_item_id' => $item->id,
                    'actual_price' => 18000,
                    'bundles' => [
                        ['bar_count' => 1, 'weight' => 10],
                    ],
                ],
            ],
        ])->assertStatus(409);
    }

    public function test_quantity_mismatch_only_warns_and_still_creates_the_receiving(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item] = $this->createPurchaseOrderWithItem(['product_type' => 'standard'], 200);

        $response = $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1000, 'received_quantity' => 150],
            ],
        ]);

        $response->assertCreated();
        $this->assertNotEmpty($response->json('warnings'));
    }

    public function test_can_filter_purchase_receivings_by_supplier_and_payment_status(): void
    {
        $admin = $this->userWithPermissions(['manage-purchase-receivings']);
        [$po, $item] = $this->createPurchaseOrderWithItem(['product_type' => 'standard'], 10);

        $this->actingAs($admin)->postJson('/api/purchase-receivings', [
            'purchase_order_id' => $po->id,
            'received_date' => '2026-09-22',
            'prepaid_amount' => 0,
            'items' => [
                ['purchase_order_item_id' => $item->id, 'actual_price' => 1000, 'received_quantity' => 10],
            ],
        ])->assertCreated();

        $this->actingAs($admin)
            ->getJson("/api/purchase-receivings?supplier_id={$po->supplier_id}")
            ->assertOk()
            ->assertJsonCount(1);

        $this->actingAs($admin)
            ->getJson('/api/purchase-receivings?payment_status=unpaid')
            ->assertOk()
            ->assertJsonCount(1);

        $this->actingAs($admin)
            ->getJson('/api/purchase-receivings?payment_status=paid')
            ->assertOk()
            ->assertJsonCount(0);
    }
}
