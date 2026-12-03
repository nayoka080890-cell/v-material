<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductManagementTest extends TestCase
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

    public function test_guest_cannot_access_products(): void
    {
        $response = $this->getJson('/api/products');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_products_permission_cannot_create_a_product(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/products', [
            'sku' => 'TON-001',
            'name' => 'Tôn lạnh',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => 20000,
            'selling_price' => 25000,
        ]);

        $response->assertForbidden();
    }

    public function test_user_with_manage_products_permission_can_create_a_product_with_distinct_purchase_and_sale_units(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create(['name' => 'Tôn']);
        $kg = Unit::factory()->create(['symbol' => 'kg']);
        $meter = Unit::factory()->create(['symbol' => 'm']);

        $response = $this->actingAs($admin)->postJson('/api/products', [
            'sku' => 'TON-001',
            'name' => 'Tôn lạnh',
            'category_id' => $category->id,
            'unit_id' => $kg->id,
            'purchase_unit_id' => $kg->id,
            'sale_unit_id' => $meter->id,
            'specification' => '9 sóng',
            'thickness' => 0.45,
            'width' => 1.2,
            'purchase_price' => 20000,
            'selling_price' => 25000,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('sku', 'TON-001');
        $response->assertJsonPath('purchase_unit.symbol', 'kg');
        $response->assertJsonPath('sale_unit.symbol', 'm');
        $this->assertDatabaseHas('products', ['sku' => 'TON-001']);
    }

    public function test_product_requires_category_and_unit(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);

        $response = $this->actingAs($admin)->postJson('/api/products', [
            'sku' => 'TON-002',
            'name' => 'Tôn kẽm',
            'purchase_price' => 1000,
            'selling_price' => 1200,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['category_id', 'unit_id']);
    }

    // Giá nhập/giá bán không bắt buộc khi tạo mới — giá thực tế chỉ biết được sau lần Nhận hàng đầu
    // tiên (PurchaseReceivingController tự cập nhật lại, xem PurchaseReceivingManagementTest).
    public function test_product_can_be_created_without_purchase_or_selling_price(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/products', [
            'sku' => 'TON-003',
            'name' => 'Tôn chưa rõ giá',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('purchase_price', '0.00');
        $response->assertJsonPath('selling_price', '0.00');
    }

    // Gửi chuỗi rỗng (như form để trống) cũng phải được chấp nhận giống như không gửi field.
    public function test_product_can_be_created_with_empty_string_prices(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/products', [
            'sku' => 'TON-004',
            'name' => 'Tôn giá rỗng',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => '',
            'selling_price' => '',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('purchase_price', '0.00');
        $response->assertJsonPath('selling_price', '0.00');
    }

    public function test_sku_must_be_unique(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $product = Product::factory()->create(['sku' => 'DUP-001']);

        $response = $this->actingAs($admin)->postJson('/api/products', [
            'sku' => 'DUP-001',
            'name' => 'Khác',
            'category_id' => $product->category_id,
            'unit_id' => $product->unit_id,
            'purchase_price' => 1000,
            'selling_price' => 1200,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('sku');
    }

    public function test_user_with_manage_products_permission_can_list_filter_update_and_delete_products(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create();
        $otherCategory = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id, 'name' => 'Sắt hộp 40x80']);
        Product::factory()->create(['category_id' => $otherCategory->id]);

        $this->actingAs($admin)->getJson('/api/products')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)
            ->getJson("/api/products?category_id={$category->id}")
            ->assertOk()
            ->assertJsonCount(1);

        $update = $this->actingAs($admin)->patchJson("/api/products/{$product->id}", [
            'selling_price' => 99999,
            'status' => 'inactive',
        ]);
        $update->assertOk();
        $update->assertJsonPath('status', 'inactive');

        $delete = $this->actingAs($admin)->deleteJson("/api/products/{$product->id}");
        $delete->assertNoContent();
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_manage_products_permission_can_manage_unit_conversions_for_a_product(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $product = Product::factory()->create();
        $kg = Unit::factory()->create(['symbol' => 'kg']);
        $meter = Unit::factory()->create(['symbol' => 'm']);

        $store = $this->actingAs($admin)->postJson("/api/products/{$product->id}/unit-conversions", [
            'from_unit_id' => $meter->id,
            'to_unit_id' => $kg->id,
            'factor' => 2.5,
            'note' => 'Ước tính theo khổ 1.2m, dày 0.45mm',
        ]);
        $store->assertCreated();
        $conversionId = $store->json('id');

        $this->actingAs($admin)
            ->getJson("/api/products/{$product->id}/unit-conversions")
            ->assertOk()
            ->assertJsonCount(1);

        $update = $this->actingAs($admin)->patchJson(
            "/api/products/{$product->id}/unit-conversions/{$conversionId}",
            ['factor' => 2.6]
        );
        $update->assertOk();
        $update->assertJsonPath('factor', '2.600000');

        $delete = $this->actingAs($admin)->deleteJson(
            "/api/products/{$product->id}/unit-conversions/{$conversionId}"
        );
        $delete->assertNoContent();
        $this->assertDatabaseMissing('product_unit_conversions', ['id' => $conversionId]);
    }

    public function test_unit_conversion_from_and_to_units_must_differ(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->postJson("/api/products/{$product->id}/unit-conversions", [
            'from_unit_id' => $unit->id,
            'to_unit_id' => $unit->id,
            'factor' => 1,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('from_unit_id');
    }

    public function test_unit_conversion_from_another_product_cannot_be_updated_via_this_product(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $productA = Product::factory()->create();
        $productB = Product::factory()->create();
        $kg = Unit::factory()->create();
        $meter = Unit::factory()->create();
        $conversion = $productA->unitConversions()->create([
            'from_unit_id' => $meter->id,
            'to_unit_id' => $kg->id,
            'factor' => 2.5,
        ]);

        $response = $this->actingAs($admin)->patchJson(
            "/api/products/{$productB->id}/unit-conversions/{$conversion->id}",
            ['factor' => 9]
        );

        $response->assertNotFound();
    }
}
