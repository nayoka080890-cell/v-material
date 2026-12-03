<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum only attaches the session guard for requests coming from a stateful (SPA) origin.
        $this->withHeader('Referer', 'http://localhost:5173');
    }

    public function test_user_can_login_with_correct_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $response->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_incorrect_password(): void
    {
        User::factory()->create([
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'staff@vmaterial.test',
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive@vmaterial.test',
            'password' => 'password',
            'status' => 'inactive',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'inactive@vmaterial.test',
            'password' => 'password',
        ]);

        $response->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_too_many_attempts(): void
    {
        User::factory()->create([
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'staff@vmaterial.test',
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->postJson('/api/login', [
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_authenticated_user_can_fetch_their_profile(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertOk();
        $response->assertJsonPath('id', $user->id);
        $response->assertJsonPath('email', $user->email);
    }

    public function test_guest_cannot_fetch_profile(): void
    {
        $response = $this->getJson('/api/user');

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);
        $this->assertAuthenticatedAs($user);

        $response = $this->postJson('/api/logout');

        $response->assertNoContent();
        $this->assertGuest('web');
    }
}
