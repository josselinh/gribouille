<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\EmailNotification;
use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\Style;
use App\Enums\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreferencesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_for_guest(): void
    {
        $this->patchJson('/api/user/preferences', ['theme' => 'dark'])->assertUnauthorized();
    }

    public function test_returns_403_for_unverified_user(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->patchJson('/api/user/preferences', ['theme' => 'dark'])->assertForbidden();
    }

    public function test_updates_theme_and_only_the_given_emails(): void
    {
        $user = User::factory()->create(['email_notifications' => [EmailNotification::AccessRequestDecided->value => true]]);

        $response = $this->actingAs($user)->patchJson('/api/user/preferences', [
            'theme' => 'dark',
            'email_notifications' => [EmailNotification::WordGroupFavorited->value => true],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.theme', 'dark')
            ->assertJsonPath('data.email_notifications', [
                'word_group_access_requested' => false,
                'group_collection_access_requested' => false,
                'access_request_decided' => true,
                'share_type_changed' => false,
                'word_group_favorited' => true,
                'group_collection_favorited' => false,
                'game_registrations' => false,
                'game_link_published' => false,
                'game_cancelled' => false,
                'game_reminders' => false,
            ]);
        $user->refresh();
        $this->assertSame(Theme::Dark, $user->theme);
        $this->assertTrue($user->wantsEmail(EmailNotification::AccessRequestDecided));
        $this->assertTrue($user->wantsEmail(EmailNotification::WordGroupFavorited));
        $this->assertFalse($user->wantsEmail(EmailNotification::GroupCollectionFavorited));
    }

    public function test_updates_the_style_without_changing_the_theme(): void
    {
        $user = User::factory()->create(['theme' => Theme::Dark]);

        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['style' => 'sober'])
            ->assertOk()
            ->assertJsonPath('data.style', 'sober')
            ->assertJsonPath('data.theme', 'dark');

        $user->refresh();
        $this->assertSame(Style::Sober, $user->style);
        $this->assertSame(Theme::Dark, $user->theme);
    }

    public function test_updates_the_interface_and_content_languages_independently(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['locale' => 'fr'])
            ->assertOk()
            ->assertJsonPath('data.locale', 'fr')
            ->assertJsonPath('data.content_locale', 'en');
        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['content_locale' => 'de'])
            ->assertOk()
            ->assertJsonPath('data.content_locale', 'de');

        $user->refresh();
        $this->assertSame(InterfaceLocale::Fr, $user->locale);
        $this->assertSame(Locale::De, $user->content_locale);
    }

    public function test_chinese_is_offered_for_the_interface_but_not_for_the_content(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['locale' => 'zh'])
            ->assertOk()
            ->assertJsonPath('data.locale', 'zh');
        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['content_locale' => 'zh'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content_locale']);

        $this->assertSame(InterfaceLocale::Zh, $user->fresh()->locale);
        $this->assertSame(Locale::En, $user->fresh()->content_locale);
    }

    public function test_turning_an_email_back_off_stops_it(): void
    {
        $user = User::factory()->wantsEmails()->create();

        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['email_notifications' => [EmailNotification::WordGroupFavorited->value => false]])
            ->assertOk();

        $this->assertFalse($user->fresh()->wantsEmail(EmailNotification::WordGroupFavorited));
    }

    public function test_accepts_the_christmas_style(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['style' => 'christmas'])
            ->assertOk()
            ->assertJsonPath('data.style', 'christmas');

        $this->assertSame(Style::Christmas, $user->fresh()->style);
    }

    public function test_rejects_unknown_theme_style_and_email_with_422(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/user/preferences', ['theme' => 'pink', 'style' => 'neon', 'locale' => 'de', 'email_notifications' => ['newsletter' => true]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'theme' => 'The selected theme is invalid.',
                'style' => 'The selected style is invalid.',
                'locale' => 'The selected language is invalid.',
                'email_notifications',
            ]);

        $this->assertSame(Theme::System, $user->fresh()->theme);
        $this->assertSame(Style::Christmas, $user->fresh()->style);
    }
}
