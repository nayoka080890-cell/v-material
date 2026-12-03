<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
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

    public function test_guest_cannot_access_suppliers(): void
    {
        $response = $this->getJson('/api/suppliers');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_suppliers_permission_cannot_create_a_supplier(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/suppliers', ['name' => 'Nhà máy Tôn Việt']);

        $response->assertForbidden();
    }

    public function test_user_with_manage_suppliers_permission_can_create_list_and_update_suppliers(): void
    {
        $admin = $this->userWithPermissions(['manage-suppliers']);

        $response = $this->actingAs($admin)->postJson('/api/suppliers', [
            'name' => 'Nhà máy Tôn Việt',
            'phone' => '0281234567',
            'address' => 'KCN Sóng Thần',
            'contact_name' => 'Anh Hùng',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('status', 'active');
        $supplierId = $response->json('id');

        $this->actingAs($admin)->getJson('/api/suppliers')->assertOk()->assertJsonCount(1);

        $update = $this->actingAs($admin)->patchJson("/api/suppliers/{$supplierId}", [
            'status' => 'inactive',
        ]);
        $update->assertOk();
        $update->assertJsonPath('status', 'inactive');
    }

    public function test_supplier_name_is_required(): void
    {
        $admin = $this->userWithPermissions(['manage-suppliers']);

        $response = $this->actingAs($admin)->postJson('/api/suppliers', ['phone' => '0281234567']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
    }

    public function test_supplier_can_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-suppliers']);
        $supplier = Supplier::factory()->create();

        $response = $this->actingAs($admin)->deleteJson("/api/suppliers/{$supplier->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    }
}
