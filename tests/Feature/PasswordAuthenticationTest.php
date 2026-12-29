<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class PasswordAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_can_register_and_use_the_returned_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'correct-horse',
            'password_confirmation' => 'correct-horse',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token']);

        $user = User::query()->sole();
        $this->assertSame('ada@example.com', $user->email);
        $this->assertTrue(Hash::check('correct-horse', $user->password));
        $this->assertNull($user->email_verified_at);

        $this->withToken($response->json('access_token'))
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'ada@example.com')
            ->assertJsonMissingPath('password');
    }

    public function test_registration_rejects_a_taken_email_and_a_weak_or_unconfirmed_password(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_person_can_log_in_with_email_and_password(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'correct-horse']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'Ada@Example.com',
            'password' => 'correct-horse',
            'token_name' => 'fam-app',
        ]);

        $response->assertOk()->assertJsonPath('token_type', 'Bearer');
        $this->assertSame('fam-app', $user->tokens()->sole()->name);
    }

    public function test_login_fails_the_same_way_for_a_wrong_password_and_an_unknown_email(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'password' => 'correct-horse']);

        $wrongPassword = $this->postJson('/api/auth/login', ['email' => 'ada@example.com', 'password' => 'nope-nope']);
        $unknownEmail = $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'correct-horse']);

        $wrongPassword->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $unknownEmail->assertUnprocessable();
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_sign_in_takes_over_an_unverified_password_account(): void
    {
        config()->set('services.google.frontend_callback_url', 'https://spa.example.com/auth/google/callback');
        $user = User::factory()->unverified()->create(['email' => 'ada@example.com', 'password' => 'set-by-a-stranger']);
        $user->createToken('stranger');

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn(SocialiteUser::fake([
            'id' => 'google-user-123',
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'email_verified' => true,
        ]));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/api/auth/google/callback')->assertRedirect();

        $user->refresh();
        $this->assertSame('google-user-123', $user->google_id);
        $this->assertFalse(Hash::check('set-by-a-stranger', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }
}
