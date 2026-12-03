<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitManagementTest extends TestCase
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

    public function test_guest_cannot_access_units(): void
    {
        $response = $this->getJson('/api/units');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_units_permission_cannot_create_a_unit(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/units', ['name' => 'Mét', 'symbol' => 'm']);

        $response->assertForbidden();
    }

    public function test_user_with_manage_units_permission_can_create_list_and_update_units(): void
    {
        $admin = $this->userWithPermissions(['manage-units']);

        $response = $this->actingAs($admin)->postJson('/api/units', [
            'name' => 'Kilôgam',
            'symbol' => 'kg',
        ]);

        $response->assertCreated();
        $unitId = $response->json('id');

        $this->actingAs($admin)->getJson('/api/units')->assertOk()->assertJsonCount(1);

        $update = $this->actingAs($admin)->patchJson("/api/units/{$unitId}", ['name' => 'Ki-lô-gam']);
        $update->assertOk();
        $update->assertJsonPath('name', 'Ki-lô-gam');
    }

    public function test_unit_symbol_must_be_unique(): void
    {
        $admin = $this->userWithPermissions(['manage-units']);
        Unit::factory()->create(['symbol' => 'kg']);

        $response = $this->actingAs($admin)->postJson('/api/units', ['name' => 'Kilo', 'symbol' => 'kg']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('symbol');
    }

    public function test_unit_in_use_by_a_product_cannot_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-units']);
        $unit = Unit::factory()->create();
        \App\Models\Product::factory()->create(['unit_id' => $unit->id]);

        $response = $this->actingAs($admin)->deleteJson("/api/units/{$unit->id}");

        $response->assertStatus(409);
        $this->assertDatabaseHas('units', ['id' => $unit->id]);
    }

    public function test_unit_not_in_use_can_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-units']);
        $unit = Unit::factory()->create();

        $response = $this->actingAs($admin)->deleteJson("/api/units/{$unit->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('units', ['id' => $unit->id]);
    }
}
