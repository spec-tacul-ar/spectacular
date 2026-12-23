<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Laravel\Socialite\Two\InvalidStateException;

class SocialiteAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public static function providerEmailClaims(): array
    {
        return [
            'GitHub verified primary email' => ['github', 'user@example.test', [], true],
            'Google Gmail verified' => ['google', 'user@gmail.com', ['email_verified' => true], true],
            'Google Workspace verified' => ['google', 'user@example.test', ['email_verified' => true, 'hd' => 'example.test'], true],
            'Google third-party email' => ['google', 'user@example.test', ['email_verified' => true], false],
            'Google unverified' => ['google', 'user@gmail.com', ['email_verified' => false], false],
            'Google missing claim' => ['google', 'user@gmail.com', [], false],
            'LinkedIn verified' => ['linkedin-openid', 'user@example.test', ['email_verified' => true], true],
            'LinkedIn unverified' => ['linkedin-openid', 'user@example.test', ['email_verified' => false], false],
            'LinkedIn missing claim' => ['linkedin-openid', 'user@example.test', [], false],
            'String claim is not a boolean' => ['linkedin-openid', 'user@example.test', ['email_verified' => 'false'], false],
        ];
    }

    #[DataProvider('providerEmailClaims')]
    public function test_social_signup_verifies_only_trusted_email_addresses(string $provider, string $email, array $claims, bool $verified): void
    {
        $this->mockSocialiteUser($provider, 'social-123', 'New Account', $email, $claims);

        $response = $this->get("/auth/{$provider}/callback");

        if ($verified) {
            $response->assertRedirect('/app');
            $account = Account::findByEmail($email);
            $this->assertAuthenticatedAs($account, 'web');
            $this->assertTrue($account->hasVerifiedEmail());
        } else {
            $response->assertForbidden()->assertSee('Please register using your email address instead');
            $this->assertGuest('web');
            $this->assertDatabaseMissing('accounts', ['email' => $email]);
        }
    }

    public function test_social_login_does_not_verify_a_different_stored_email(): void
    {
        $account = Account::factory()->unverified()->create([
            'email' => 'original@example.test',
            'socialite_provider' => 'google',
            'socialite_provider_id' => 'social-123',
        ]);

        $this->mockSocialiteUser('google', 'social-123', 'Existing Account', 'other@gmail.com', ['email_verified' => true]);

        $this->get('/auth/google/callback')->assertRedirect('/app');

        $this->assertAuthenticatedAs($account, 'web');
        $this->assertNull($account->fresh()->email_verified_at);
    }

    public function test_social_login_can_verify_the_matching_stored_email(): void
    {
        $account = Account::factory()->unverified()->create([
            'email' => 'user@gmail.com',
            'socialite_provider' => 'google',
            'socialite_provider_id' => 'social-123',
        ]);

        $this->mockSocialiteUser('google', 'social-123', 'Existing Account', 'user@gmail.com', ['email_verified' => true]);

        $this->get('/auth/google/callback')->assertRedirect('/app');

        $this->assertNotNull($account->fresh()->email_verified_at);
    }

    public function test_socialite_routes_reject_unknown_providers_before_resolving_a_driver(): void
    {
        Socialite::shouldReceive('driver')->never();

        $this->get('/auth/not-configured/redirect')->assertNotFound();
        $this->get('/auth/not-configured/callback')->assertNotFound();
    }

    public function test_socialite_signup_follows_registration_flag(): void
    {
        config(['spectacular.registration' => false]);
        $this->mockSocialiteUser('github', 'social-123', 'New Account', 'new@example.test');

        $this->get('/auth/github/callback')
            ->assertNotFound();

        $this->assertGuest('web');
        $this->assertDatabaseMissing('accounts', [
            'email' => 'new@example.test',
        ]);
    }

    public function test_socialite_login_allows_existing_social_accounts_when_registration_is_disabled(): void
    {
        config(['spectacular.registration' => false]);

        $account = Account::factory()->create([
            'socialite_provider' => 'github',
            'socialite_provider_id' => 'social-123',
        ]);

        $this->mockSocialiteUser('github', 'social-123', 'Existing Account', $account->email);

        $this->get('/auth/github/callback')
            ->assertRedirect('/app');

        $this->assertAuthenticatedAs($account, 'web');
    }

    public function test_socialite_callback_reports_when_email_belongs_to_an_unlinked_account(): void
    {
        Account::factory()->create([
            'email' => 'existing@example.test',
        ]);

        $this->mockSocialiteUser('github', 'social-123', 'Existing Account', 'existing@example.test');

        $this->get('/auth/github/callback')
            ->assertStatus(409)
            ->assertSee('already exists')
            ->assertSee('not connected to this social login provider');
    }

    public function test_socialite_callback_shows_an_error_when_the_oauth_state_is_invalid(): void
    {
        $socialiteProvider = Mockery::mock(Provider::class);
        $socialiteProvider->shouldReceive('user')
            ->once()
            ->andThrow(new InvalidStateException());

        Socialite::shouldReceive('driver')
            ->once()
            ->with('github')
            ->andReturn($socialiteProvider);

        $this->get('/auth/github/callback')
            ->assertBadRequest()
            ->assertSee('Authentication error');
    }

    private function mockSocialiteUser(string $provider, string $id, string $name, string $email, array $claims = []): void
    {
        $socialUser = (new User())->setRaw(['email' => $email, ...$claims])->map([
            'id' => $id,
            'name' => $name,
            'email' => $email,
        ]);

        $socialiteProvider = Mockery::mock(Provider::class);
        $socialiteProvider->shouldReceive('user')
            ->once()
            ->andReturn($socialUser);

        Socialite::shouldReceive('driver')
            ->once()
            ->with($provider)
            ->andReturn($socialiteProvider);
    }
}
