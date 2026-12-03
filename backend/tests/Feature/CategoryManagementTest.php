<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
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

    public function test_guest_cannot_access_categories(): void
    {
        $response = $this->getJson('/api/categories');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_products_permission_cannot_create_a_category(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/categories', ['name' => 'Tôn']);

        $response->assertForbidden();
    }

    public function test_user_with_manage_products_permission_can_create_a_category(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);

        $response = $this->actingAs($admin)->postJson('/api/categories', [
            'name' => 'Tôn',
            'description' => 'Nhóm hàng tôn',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('name', 'Tôn');
        $this->assertDatabaseHas('categories', ['name' => 'Tôn']);
    }

    public function test_category_name_must_be_unique(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        Category::factory()->create(['name' => 'Tôn']);

        $response = $this->actingAs($admin)->postJson('/api/categories', ['name' => 'Tôn']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
    }

    public function test_user_with_manage_products_permission_can_list_and_update_categories(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create(['name' => 'Sắt']);

        $this->actingAs($admin)->getJson('/api/categories')->assertOk()->assertJsonCount(1);

        $response = $this->actingAs($admin)->patchJson("/api/categories/{$category->id}", [
            'name' => 'Sắt hộp',
            'status' => 'inactive',
        ]);

        $response->assertOk();
        $response->assertJsonPath('name', 'Sắt hộp');
        $response->assertJsonPath('status', 'inactive');
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create();
        \App\Models\Product::factory()->create(['category_id' => $category->id]);

        $response = $this->actingAs($admin)->deleteJson("/api/categories/{$category->id}");

        $response->assertStatus(409);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_category_without_products_can_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-products']);
        $category = Category::factory()->create();

        $response = $this->actingAs($admin)->deleteJson("/api/categories/{$category->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }
}
