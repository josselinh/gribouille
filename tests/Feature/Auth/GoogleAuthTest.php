<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirects_to_google(): void
    {
        Socialite::fake('google');

        $this->get('/auth/google/redirect?back=/fr/login')->assertRedirect();
    }

    public function test_signs_up_a_visitor_with_their_google_account(): void
    {
        $this->fakeGoogleUser(['id' => 'google-1', 'name' => 'Alice Martin', 'email' => 'alice@example.com', 'avatar' => 'https://example.com/alice.jpg']);

        $this->withSession(['google_auth' => ['back' => '/fr/register', 'redirect' => null, 'locale' => 'fr']])
            ->get('/auth/google/callback')
            ->assertRedirect(url('/fr'));

        $user = User::where('google_id', 'google-1')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Alice Martin', $user->name);
        $this->assertSame('alice@example.com', $user->email);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertSame('fr', $user->locale->value);
        $this->assertSame('https://example.com/alice.jpg', $user->avatar_url);
    }

    public function test_gives_a_new_account_a_free_pseudo(): void
    {
        User::factory()->create(['name' => 'Alice Martin']);
        $this->fakeGoogleUser(['name' => 'Alice Martin', 'email' => 'alice@example.com']);

        $this->get('/auth/google/callback');

        $this->assertSame('Alice Martin 2', User::where('email', 'alice@example.com')->sole()->name);
    }

    public function test_logs_in_the_user_the_google_account_is_linked_to_and_goes_to_the_page_asked(): void
    {
        $user = User::factory()->create(['google_id' => 'google-1', 'email' => 'old@example.com', 'avatar_url' => 'https://example.com/old.jpg']);
        $this->fakeGoogleUser(['id' => 'google-1', 'email' => 'new@example.com', 'avatar' => 'https://example.com/new.jpg']);

        $this->withSession(['google_auth' => ['back' => '/login', 'redirect' => '/groups/new', 'locale' => null]])
            ->get('/auth/google/callback')
            ->assertRedirect('/groups/new');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('https://example.com/new.jpg', $user->fresh()->avatar_url);
    }

    public function test_links_the_google_account_to_the_verified_account_with_its_address(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);
        $this->fakeGoogleUser(['id' => 'google-1', 'email' => 'alice@example.com']);

        $this->get('/auth/google/callback');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-1', $user->fresh()->google_id);
        $this->assertSame(1, User::count());
    }

    public function test_does_not_log_in_the_unverified_account_with_its_address(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'alice@example.com']);
        $this->fakeGoogleUser(['email' => 'alice@example.com']);

        $this->withSession(['google_auth' => ['back' => '/fr/login', 'redirect' => null, 'locale' => null]])
            ->get('/auth/google/callback')
            ->assertRedirect('/fr/login?google_error=email_taken');

        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_refuses_a_google_account_without_a_verified_address(): void
    {
        User::factory()->create(['email' => 'alice@example.com']);
        $this->fakeGoogleUser(['email' => 'alice@example.com', 'email_verified' => false]);

        $this->get('/auth/google/callback')->assertRedirect('/login?google_error=unverified_email');

        $this->assertGuest();
        $this->assertNull(User::where('email', 'alice@example.com')->sole()->google_id);
    }

    public function test_goes_back_with_an_error_when_the_user_cancels(): void
    {
        $this->withSession(['google_auth' => ['back' => '/register', 'redirect' => null, 'locale' => null]])
            ->get('/auth/google/callback?error=access_denied')
            ->assertRedirect('/register?google_error=failed');

        $this->assertGuest();
    }

    public function test_links_a_google_account_to_the_logged_in_user(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);
        $this->fakeGoogleUser(['id' => 'google-1', 'email' => 'alice@gmail.com']);

        $this->actingAs($user)
            ->withSession(['google_auth' => ['back' => '/fr/user/security', 'redirect' => null, 'locale' => null]])
            ->get('/auth/google/callback')
            ->assertRedirect('/fr/user/security?google=linked');

        $this->assertSame('google-1', $user->fresh()->google_id);
    }

    public function test_does_not_link_a_google_account_linked_to_someone_else(): void
    {
        User::factory()->create(['google_id' => 'google-1']);
        $user = User::factory()->create();
        $this->fakeGoogleUser(['id' => 'google-1']);

        $this->actingAs($user)
            ->withSession(['google_auth' => ['back' => '/user/security', 'redirect' => null, 'locale' => null]])
            ->get('/auth/google/callback')
            ->assertRedirect('/user/security?google_error=already_linked');

        $this->assertNull($user->fresh()->google_id);
    }

    public function test_keeps_only_internal_paths_to_come_back_to(): void
    {
        Socialite::fake('google');

        $this->get('/auth/google/redirect?back=//evil.example&redirect=https://evil.example')
            ->assertSessionHas('google_auth', ['back' => '/login', 'redirect' => null, 'locale' => null]);
    }

    public function test_unlinks_the_google_account_of_a_user_with_a_password(): void
    {
        $user = User::factory()->create(['google_id' => 'google-1', 'avatar_url' => 'https://example.com/alice.jpg']);

        $this->actingAs($user)->deleteJson('/api/user/google')
            ->assertOk()
            ->assertJsonPath('data.has_google', false)
            ->assertJsonPath('data.avatar_url', null);

        $this->assertNull($user->fresh()->google_id);
    }

    public function test_does_not_unlink_the_google_account_of_a_user_without_a_password(): void
    {
        $user = User::factory()->signedUpWithGoogle()->create();

        $this->actingAs($user)->deleteJson('/api/user/google')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['google' => 'Set a password before unlinking your Google account, or you could no longer log in.']);

        $this->assertNotNull($user->fresh()->google_id);
    }

    public function test_a_user_without_a_password_sets_one_without_a_current_password(): void
    {
        $user = User::factory()->signedUpWithGoogle()->create();

        $this->actingAs($user)
            ->putJson('/user/password', ['password' => 'a-new-strong-password', 'password_confirmation' => 'a-new-strong-password'])
            ->assertOk();

        $this->assertTrue(password_verify('a-new-strong-password', $user->fresh()->password));
    }

    public function test_cannot_log_in_with_a_password_to_an_account_without_one(): void
    {
        $user = User::factory()->signedUpWithGoogle()->create();

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_a_user_without_a_password_deletes_their_account_without_one(): void
    {
        $user = User::factory()->signedUpWithGoogle()->create();

        $this->actingAs($user)->deleteJson('/api/user')->assertNoContent();

        $this->assertModelMissing($user);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fakeGoogleUser(array $attributes): void
    {
        Socialite::fake('google', GoogleUser::fake(['email_verified' => true, ...$attributes]));
    }
}
