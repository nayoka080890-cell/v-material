<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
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

    public function test_guest_cannot_access_customers(): void
    {
        $response = $this->getJson('/api/customers');

        $response->assertUnauthorized();
    }

    public function test_user_without_manage_customers_permission_cannot_create_a_customer(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/customers', ['name' => 'Anh Ba']);

        $response->assertForbidden();
    }

    public function test_user_with_manage_customers_permission_can_create_list_and_update_customers(): void
    {
        $admin = $this->userWithPermissions(['manage-customers']);

        $response = $this->actingAs($admin)->postJson('/api/customers', [
            'name' => 'Công ty Anh Ba',
            'phone' => '0901234567',
            'address' => '123 Lê Lợi',
            'contact_name' => 'Chị Ba',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('status', 'active');
        $customerId = $response->json('id');

        $this->actingAs($admin)->getJson('/api/customers')->assertOk()->assertJsonCount(1);

        $update = $this->actingAs($admin)->patchJson("/api/customers/{$customerId}", [
            'status' => 'inactive',
        ]);
        $update->assertOk();
        $update->assertJsonPath('status', 'inactive');
    }

    public function test_customer_name_is_required(): void
    {
        $admin = $this->userWithPermissions(['manage-customers']);

        $response = $this->actingAs($admin)->postJson('/api/customers', ['phone' => '0901234567']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
    }

    public function test_customer_can_be_searched_by_name_or_phone(): void
    {
        $admin = $this->userWithPermissions(['manage-customers']);
        Customer::factory()->create(['name' => 'Công ty Xây Dựng An Phát', 'phone' => '0909111222']);
        Customer::factory()->create(['name' => 'Cửa hàng Vật Liệu Tân Bình', 'phone' => '0938333444']);

        $response = $this->actingAs($admin)->getJson('/api/customers?search=An+Phát');

        $response->assertOk()->assertJsonCount(1);
    }

    public function test_customer_can_be_deleted(): void
    {
        $admin = $this->userWithPermissions(['manage-customers']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->deleteJson("/api/customers/{$customer->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);
    }
}
