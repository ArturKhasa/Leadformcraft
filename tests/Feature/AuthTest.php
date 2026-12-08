<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()->assertJsonPath('user.email', 'test@example.com');
        $response->assertJsonMissingPath('user.password');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    }

    public function test_registration_saves_the_advertising_tags_the_user_arrived_with(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'ads@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'utm_source' => 'yandex',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'winter_sale',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'ads@example.com',
            'utm_source' => 'yandex',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'winter_sale',
        ]);
    }

    public function test_registration_succeeds_when_advertising_tags_are_missing_malformed_or_too_long(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'broken-tags@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'utm_source' => ['yandex'],
            'utm_medium' => '   ',
            'utm_campaign' => str_repeat('a', 300),
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'broken-tags@example.com',
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => str_repeat('a', 255),
        ]);
    }

    public function test_registration_rejects_duplicate_email_and_mismatched_password(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'taken@example.com',
            'password' => 'password123',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_current_user_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();

        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_user_can_logout(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/logout')->assertNoContent();

        $this->assertGuest();
    }

    public function test_spa_routes_are_served_by_the_app_view(): void
    {
        $this->get('/login')->assertOk()->assertSee('id="app"', false);
        $this->get('/register')->assertOk()->assertSee('id="app"', false);
    }
}
