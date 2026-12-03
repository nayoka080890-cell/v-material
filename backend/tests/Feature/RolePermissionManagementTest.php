<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionManagementTest extends TestCase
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

    public function test_user_with_manage_roles_permission_can_create_a_role_with_permissions(): void
    {
        $admin = $this->userWithPermissions(['manage-roles']);
        $permission = Permission::factory()->create(['name' => 'manage-warehouses']);

        $response = $this->actingAs($admin)->postJson('/api/roles', [
            'name' => 'Quản lý kho',
            'description' => 'Quản lý tồn kho',
            'permission_ids' => [$permission->id],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('name', 'Quản lý kho');
        $this->assertDatabaseHas('roles', ['name' => 'Quản lý kho']);
        $this->assertDatabaseHas('permission_role', [
            'permission_id' => $permission->id,
        ]);
    }

    public function test_user_without_manage_roles_permission_cannot_create_a_role(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/roles', [
            'name' => 'Quản lý kho',
        ]);

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_roles(): void
    {
        $response = $this->getJson('/api/roles');

        $response->assertUnauthorized();
    }

    public function test_user_with_manage_roles_permission_can_list_roles(): void
    {
        $admin = $this->userWithPermissions(['manage-roles']);
        Role::factory()->count(2)->create();

        $response = $this->actingAs($admin)->getJson('/api/roles');

        $response->assertOk();
        $response->assertJsonCount(3); // 2 created + the admin's own role
    }

    public function test_user_with_manage_roles_permission_can_update_role_name_and_permissions(): void
    {
        $admin = $this->userWithPermissions(['manage-roles']);
        $role = Role::factory()->create(['name' => 'Nhân viên bán hàng']);
        $permission = Permission::factory()->create(['name' => 'manage-warehouses']);

        $response = $this->actingAs($admin)->patchJson("/api/roles/{$role->id}", [
            'name' => 'Nhân viên kho',
            'permission_ids' => [$permission->id],
        ]);

        $response->assertOk();
        $response->assertJsonPath('name', 'Nhân viên kho');
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);
    }

    public function test_user_with_manage_roles_permission_can_delete_a_role(): void
    {
        $admin = $this->userWithPermissions(['manage-roles']);
        $role = Role::factory()->create();

        $response = $this->actingAs($admin)->deleteJson("/api/roles/{$role->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_user_with_manage_roles_permission_can_list_permissions(): void
    {
        $admin = $this->userWithPermissions(['manage-roles']);
        Permission::factory()->count(2)->create();

        $response = $this->actingAs($admin)->getJson('/api/permissions');

        $response->assertOk();
        $response->assertJsonCount(3); // 2 created + the admin's own 'manage-roles' permission
    }

    public function test_user_with_manage_users_permission_can_assign_a_role_to_a_user(): void
    {
        $admin = $this->userWithPermissions(['manage-users']);
        $role = Role::factory()->create();
        $employee = User::factory()->create(['role_id' => null]);

        $response = $this->actingAs($admin)->patchJson("/api/users/{$employee->id}/role", [
            'role_id' => $role->id,
        ]);

        $response->assertOk();
        $response->assertJsonPath('role.id', $role->id);
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'role_id' => $role->id]);
    }

    public function test_user_without_manage_users_permission_cannot_assign_a_role(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $employee = User::factory()->create(['role_id' => null]);

        $response = $this->actingAs($user)->patchJson("/api/users/{$employee->id}/role", [
            'role_id' => $role->id,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'role_id' => null]);
    }
}
