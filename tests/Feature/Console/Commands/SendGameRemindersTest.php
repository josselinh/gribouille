<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Game;
use App\Models\User;
use App\Notifications\Games\GameLinkMissing;
use App\Notifications\Games\GameLinkPublished;
use App\Notifications\Games\GameReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendGameRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminds_once_the_day_before_the_players_who_chose_it(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addHours(23)->addMinutes(30))->create();
        $game->players()->attach($asked = User::factory()->create(), ['reminder' => 'day']);
        $game->players()->attach($hourBefore = User::factory()->create(), ['reminder' => 'hour']);
        $game->players()->attach($withoutReminder = User::factory()->create(), ['reminder' => null]);

        $this->artisan('games:send-reminders')->assertSuccessful();
        $this->artisan('games:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($asked, GameReminder::class, 1);
        Notification::assertSentTo($asked, GameReminder::class, fn (GameReminder $notification): bool => $notification->reminder === 'day');
        Notification::assertNotSentTo([$hourBefore, $withoutReminder], GameReminder::class);
    }

    public function test_reminds_the_hour_before_but_not_too_late_nor_for_a_cancelled_game(): void
    {
        Notification::fake();
        $soon = Game::factory()->startingAt(now()->addMinutes(50))->create();
        $tooLate = Game::factory()->startingAt(now()->addMinutes(20))->create();
        $cancelled = Game::factory()->startingAt(now()->addMinutes(50))->cancelled()->create();
        $player = User::factory()->create();
        foreach ([$soon, $tooLate, $cancelled] as $game) {
            $game->players()->attach($player, ['reminder' => 'hour']);
        }

        $this->artisan('games:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($player, GameReminder::class, 1);
        Notification::assertSentTo($player, GameReminder::class, fn (GameReminder $notification): bool => $notification->game->is($soon)
            && $notification->reminder === 'hour');
    }

    public function test_tells_the_players_once_of_a_link_published_earlier_when_they_start_seeing_it(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addMinutes(Game::LINK_OPENS_MINUTES_BEFORE + 1))->create(['room_url' => 'https://skribbl.io/?AbCd1234']);
        $game->players()->attach($withReminder = User::factory()->create(), ['reminder' => 'hour']);
        $game->players()->attach($withoutReminder = User::factory()->create(), ['reminder' => null]);

        $this->artisan('games:send-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travel(1)->minutes();
        $this->artisan('games:send-reminders')->assertSuccessful();
        $this->artisan('games:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($withReminder, GameLinkPublished::class, 1);
        Notification::assertSentToTimes($withoutReminder, GameLinkPublished::class, 1);
        Notification::assertNotSentTo($game->organizer, GameLinkPublished::class);
    }

    public function test_tells_the_organizer_once_when_the_link_is_still_missing_an_hour_before(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addMinutes(Game::LINK_MISSING_MINUTES_BEFORE + 1))->create();
        $published = Game::factory()->startingAt(now()->addMinutes(Game::LINK_MISSING_MINUTES_BEFORE))->create(['room_url' => 'https://skribbl.io/?AbCd1234']);
        $onGribouille = Game::factory()->onGribouille()->startingAt(now()->addMinutes(Game::LINK_MISSING_MINUTES_BEFORE))->create();

        $this->artisan('games:send-reminders')->assertSuccessful();
        Notification::assertNotSentTo($game->organizer, GameLinkMissing::class);

        $this->travel(1)->minutes();
        $this->artisan('games:send-reminders')->assertSuccessful();
        $this->artisan('games:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($game->organizer, GameLinkMissing::class, 1);
        Notification::assertNotSentTo([$published->organizer, $onGribouille->organizer], GameLinkMissing::class);
    }
}
