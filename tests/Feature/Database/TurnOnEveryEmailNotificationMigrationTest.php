<?php

namespace Tests\Feature\Database;

use App\Enums\EmailNotification;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TurnOnEveryEmailNotificationMigrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The optional emails when the migration was written: those added since are on while missing.
     *
     * @var list<string>
     */
    private const array KINDS_OF_THE_MIGRATION = [
        'word_group_access_requested',
        'group_collection_access_requested',
        'access_request_decided',
        'share_type_changed',
        'word_group_favorited',
        'group_collection_favorited',
        'game_registrations',
        'game_link_published',
        'game_cancelled',
        'game_reminders',
    ];

    public function test_turns_on_every_email_of_existing_users_but_those_they_turned_off(): void
    {
        $untouched = User::factory()->create(['email_notifications' => null]);
        $withChoices = User::factory()->create(['email_notifications' => [
            EmailNotification::GameReminders->value => true,
            EmailNotification::WordGroupFavorited->value => false,
        ]]);

        $this->migration()->up();

        $this->assertPreferences(array_fill_keys(self::KINDS_OF_THE_MIGRATION, true), $untouched);
        $this->assertPreferences(
            [...array_fill_keys(self::KINDS_OF_THE_MIGRATION, true), EmailNotification::WordGroupFavorited->value => false],
            $withChoices,
        );
    }

    /**
     * The stored preferences of the user, whose keys the database may have reordered.
     *
     * @param  array<string, bool>  $expected
     */
    private function assertPreferences(array $expected, User $user): void
    {
        $actual = $user->fresh()->email_notifications;
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_04_173932_turn_on_every_email_notification_of_users.php');
    }
}
