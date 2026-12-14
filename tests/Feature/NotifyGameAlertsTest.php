<?php

namespace Tests\Feature;

use App\Enums\GameDrawers;
use App\Enums\GameLocation;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Enums\WordGroupsMatch;
use App\Jobs\NotifyGameAlerts;
use App\Models\Game;
use App\Models\GameAlert;
use App\Models\User;
use App\Models\WordGroup;
use App\Notifications\Games\GameAlertMatched;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotifyGameAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_planning_rescheduling_and_making_public_dispatch_notify_job(): void
    {
        Bus::fake([NotifyGameAlerts::class]);

        $organizer = User::factory()->create();
        $group = WordGroup::factory()->create(['language' => Locale::Fr, 'visibility' => Visibility::Public]);

        $game = Game::plan($organizer, Locale::Fr, [$group->id], [
            'title' => 'Soirée Noël',
            'visibility' => Visibility::Private,
            'scheduled_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHour(),
            'timezone' => 'Europe/Paris',
            'location' => GameLocation::Gribouille,
            'capacity' => 8,
            'turn_seconds' => 60,
            'choosing_seconds' => 15,
            'word_choices' => 3,
            'revealed_letters' => 1,
        ]);

        Bus::assertDispatched(NotifyGameAlerts::class, fn (NotifyGameAlerts $job): bool => $job->game->is($game));

        $this->actingAs($organizer)
            ->putJson("/api/games/{$game->id}/visibility", ['visibility' => Visibility::Public->value])
            ->assertOk();

        Bus::assertDispatchedTimes(NotifyGameAlerts::class, 2);

        $rescheduled = $game->reschedule([
            'title' => 'Soirée Noël 2',
            'visibility' => Visibility::Public,
            'scheduled_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
            'timezone' => 'Europe/Paris',
            'location' => GameLocation::Gribouille,
            'capacity' => 8,
            'turn_seconds' => 60,
            'choosing_seconds' => 15,
            'word_choices' => 3,
            'revealed_letters' => 1,
        ]);

        Bus::assertDispatched(NotifyGameAlerts::class, fn (NotifyGameAlerts $job): bool => $job->game->is($rescheduled));
    }

    public function test_notify_job_matches_filters_deduplicates_per_user_and_respects_channels(): void
    {
        Notification::fake();

        $organizer = User::factory()->create(['name' => 'Alice Organisatrice']);
        $groupA = WordGroup::factory()->create(['language' => Locale::Fr, 'visibility' => Visibility::Public]);
        $groupB = WordGroup::factory()->create(['language' => Locale::Fr, 'visibility' => Visibility::Public]);

        // Friday 2026-12-25 20:00 Europe/Paris (19:00 UTC) -> evening, weekday 5.
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        $scheduledAt = Carbon::parse('2026-12-25 20:00:00', 'Europe/Paris')->utc();

        $game = Game::factory()->create([
            'organizer_id' => $organizer->id,
            'language' => Locale::Fr,
            'title' => 'Partie spéciale Noël',
            'visibility' => Visibility::Public,
            'scheduled_at' => $scheduledAt,
            'ends_at' => $scheduledAt->copy()->addMinutes(45),
            'timezone' => 'Europe/Paris',
            'location' => GameLocation::Gribouille,
            'capacity' => 8,
            'turn_seconds' => 60,
            'choosing_seconds' => 15,
            'only_organizer_draws' => true,
        ]);
        $game->wordGroups()->attach([$groupA->id, $groupB->id]);

        // Organizer's own alert should never notify them.
        GameAlert::factory()->create([
            'user_id' => $organizer->id,
            'language' => Locale::Fr,
            'filters' => [],
        ]);

        // User with 2 matching alerts -> 1 notification with database & mail (game_alerts email enabled by default).
        $multiUser = User::factory()->create();
        GameAlert::factory()->create([
            'user_id' => $multiUser->id,
            'language' => Locale::Fr,
            'timezone' => 'Europe/Paris',
            'filters' => [
                'q' => 'Noël',
                'word_groups' => [$groupA->id, $groupB->id],
                'word_groups_match' => WordGroupsMatch::All->value,
                'time_slots' => ['evening'],
                'weekdays' => [5],
                'sizes' => ['medium'],
                'locations' => ['gribouille'],
                'drawers' => GameDrawers::Organizer->value,
                'organizer' => 'Alice',
            ],
        ]);
        GameAlert::factory()->create([
            'user_id' => $multiUser->id,
            'language' => Locale::Fr,
            'filters' => [],
        ]);

        // User who opted out of game_alerts emails -> database only.
        $inAppOnlyUser = User::factory()->create([
            'email_notifications' => ['game_alerts' => false],
        ]);
        GameAlert::factory()->create([
            'user_id' => $inAppOnlyUser->id,
            'language' => Locale::Fr,
            'filters' => [],
        ]);

        // User with alert in another language -> not notified.
        $otherLangUser = User::factory()->create();
        GameAlert::factory()->create([
            'user_id' => $otherLangUser->id,
            'language' => Locale::En,
            'filters' => [],
        ]);

        // User with non-matching weekday -> not notified.
        $wrongDayUser = User::factory()->create();
        GameAlert::factory()->create([
            'user_id' => $wrongDayUser->id,
            'language' => Locale::Fr,
            'timezone' => 'Europe/Paris',
            'filters' => ['weekdays' => [1]],
        ]);

        (new NotifyGameAlerts($game))->handle();

        Notification::assertNotSentTo($organizer, GameAlertMatched::class);
        Notification::assertNotSentTo($otherLangUser, GameAlertMatched::class);
        Notification::assertNotSentTo($wrongDayUser, GameAlertMatched::class);

        Notification::assertSentToTimes($multiUser, GameAlertMatched::class, 1);
        Notification::assertSentTo($multiUser, GameAlertMatched::class, function (GameAlertMatched $notification) use ($game, $multiUser): bool {
            return $notification->game->is($game)
                && $notification->via($multiUser) === ['database', 'mail'];
        });

        Notification::assertSentTo($inAppOnlyUser, GameAlertMatched::class, function (GameAlertMatched $notification) use ($inAppOnlyUser): bool {
            return $notification->via($inAppOnlyUser) === ['database'];
        });

        Carbon::setTestNow();
    }

    public function test_private_game_only_notifies_users_who_can_view_it(): void
    {
        Notification::fake();

        $organizer = User::factory()->create();
        $viewer = User::factory()->create();
        $stranger = User::factory()->create();

        $game = Game::factory()->create([
            'organizer_id' => $organizer->id,
            'language' => Locale::En,
            'visibility' => Visibility::Private,
            'scheduled_at' => now()->addDays(2),
        ]);
        $game->viewers()->attach($viewer->id);

        GameAlert::factory()->create(['user_id' => $viewer->id, 'language' => Locale::En]);
        GameAlert::factory()->create(['user_id' => $stranger->id, 'language' => Locale::En]);

        (new NotifyGameAlerts($game))->handle();

        Notification::assertSentTo($viewer, GameAlertMatched::class);
        Notification::assertNotSentTo($stranger, GameAlertMatched::class);
    }
}
