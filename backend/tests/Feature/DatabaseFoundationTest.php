<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_can_have_many_permissions(): void
    {
        $role = Role::factory()->create();
        $permissions = Permission::factory()->count(3)->create();

        $role->permissions()->attach($permissions);

        $this->assertCount(3, $role->fresh()->permissions);
    }

    public function test_permission_can_belong_to_many_roles(): void
    {
        $permission = Permission::factory()->create();
        $roles = Role::factory()->count(2)->create();

        $permission->roles()->attach($roles);

        $this->assertCount(2, $permission->fresh()->roles);
    }

    public function test_user_is_assigned_to_a_role_and_inherits_its_permissions(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create(['name' => 'manage-warehouses']);
        $role->permissions()->attach($permission);

        $user = User::factory()->create(['role_id' => $role->id]);

        $this->assertTrue($user->hasPermission('manage-warehouses'));
        $this->assertFalse($user->hasPermission('unknown-permission'));
    }

    public function test_user_without_role_has_no_permissions(): void
    {
        $user = User::factory()->create(['role_id' => null]);

        $this->assertFalse($user->hasPermission('manage-warehouses'));
    }

    public function test_user_has_default_active_status(): void
    {
        $user = User::factory()->create();

        $this->assertSame('active', $user->status);
    }

    public function test_deleting_a_role_does_not_delete_users_but_nulls_their_role(): void
    {
        $role = Role::factory()->create();
        $user = User::factory()->create(['role_id' => $role->id]);

        $role->delete();

        $this->assertNull($user->fresh()->role_id);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_warehouse_has_required_foundation_fields(): void
    {
        $warehouse = Warehouse::factory()->create([
            'name' => 'Kho phụ',
            'code' => 'WH-002',
        ]);

        $this->assertDatabaseHas('warehouses', [
            'name' => 'Kho phụ',
            'code' => 'WH-002',
            'status' => 'active',
        ]);
    }

    public function test_role_name_must_be_unique(): void
    {
        Role::factory()->create(['name' => 'Manager']);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Role::factory()->create(['name' => 'Manager']);
    }
}
