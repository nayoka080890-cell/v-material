<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseManagementTest extends TestCase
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

    public function test_guest_cannot_access_warehouses(): void
    {
        $response = $this->getJson('/api/warehouses');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_warehouses_permission_cannot_create_a_warehouse(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/warehouses', ['name' => 'Kho phụ']);

        $response->assertForbidden();
    }

    public function test_user_with_manage_warehouses_permission_can_create_list_and_update_warehouses(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouses']);

        $response = $this->actingAs($admin)->postJson('/api/warehouses', [
            'name' => 'Kho phụ',
            'code' => 'SUB',
            'address' => '456 Nguyễn Trãi',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('status', 'active');
        $warehouseId = $response->json('id');

        $this->actingAs($admin)->getJson('/api/warehouses')->assertOk()->assertJsonCount(1);

        $update = $this->actingAs($admin)->patchJson("/api/warehouses/{$warehouseId}", [
            'status' => 'inactive',
        ]);
        $update->assertOk();
        $update->assertJsonPath('status', 'inactive');
    }

    public function test_warehouse_code_must_be_unique(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouses']);
        Warehouse::factory()->create(['code' => 'SUB']);

        $response = $this->actingAs($admin)->postJson('/api/warehouses', ['name' => 'Kho khác', 'code' => 'SUB']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('code');
    }

    public function test_warehouse_can_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-warehouses']);
        $warehouse = Warehouse::factory()->create();

        $response = $this->actingAs($admin)->deleteJson("/api/warehouses/{$warehouse->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('warehouses', ['id' => $warehouse->id]);
    }
}
