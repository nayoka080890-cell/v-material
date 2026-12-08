<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_use_bearer_token_without_a_session(): void
    {
        $user = User::factory()->create([
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $response = $this->withHeader('Origin', 'https://v-material-fontend.onrender.com')
            ->postJson('/api/login', [
                'email' => 'staff@vmaterial.test',
                'password' => 'password',
            ]);

        $response->assertOk()->assertJsonStructure(['token']);
        $token = $response->json('token');
        $this->assertNotNull($user->tokens()->first()->expires_at);
        Auth::forgetGuards();

        $this->withToken($token)->getJson('/api/user')
            ->assertOk()->assertJsonPath('id', $user->id);
    }

    public function test_user_cannot_login_with_incorrect_password(): void
    {
        User::factory()->create([
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'staff@vmaterial.test',
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive@vmaterial.test',
            'password' => 'password',
            'status' => 'inactive',
        ]);

        $this->postJson('/api/login', [
            'email' => 'inactive@vmaterial.test',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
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
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'staff@vmaterial.test',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_guest_cannot_fetch_profile(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_expired_token_cannot_fetch_profile(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('browser', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_frontend_can_send_authorization_header(): void
    {
        config()->set('cors', require config_path('cors.php'));

        $this->call('OPTIONS', '/api/user', server: [
            'HTTP_ORIGIN' => 'https://v-material-fontend.onrender.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
        ])->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://v-material-fontend.onrender.com')
            ->assertHeader('Access-Control-Allow-Headers', 'authorization');
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('browser')->plainTextToken;
        $otherToken = $user->createToken('other-browser')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertNoContent();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/api/user')->assertOk();
    }
}
