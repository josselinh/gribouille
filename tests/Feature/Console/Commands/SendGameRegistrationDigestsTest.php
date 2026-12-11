<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Game;
use App\Models\User;
use App\Notifications\Games\GameRegistrationsDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendGameRegistrationDigestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_emails_the_new_players_once_a_day_from_8_pm_in_the_time_zone_of_the_game(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 19:50', 'Europe/Paris'));
        $organizer = User::factory()->create();
        $game = Game::factory()->organizedBy($organizer)
            ->startingAt(now()->addDays(3))
            ->create();
        $game->register(User::factory()->create(['name' => 'Alice']));
        $game->register(User::factory()->create(['name' => 'Bob']));

        $this->artisan('games:send-registration-digests')->assertSuccessful();
        Notification::assertNotSentTo($organizer, GameRegistrationsDigest::class);

        $this->travelTo(Carbon::parse('2026-12-01 20:00', 'Europe/Paris'));
        $this->artisan('games:send-registration-digests')->assertSuccessful();
        Notification::assertSentTo($organizer, GameRegistrationsDigest::class, function (GameRegistrationsDigest $notification) use ($organizer): bool {
            $mail = $notification->toMail($organizer);

            return $notification->playerNames === ['Alice', 'Bob']
                && $mail->subject === '2 new players for your game “'.$notification->game->title.'”'
                && $mail->introLines[1] === '3 of the 8 seats are now taken.';
        });
        $game->register(User::factory()->create(['name' => 'Carol']));
        $this->artisan('games:send-registration-digests')->assertSuccessful();
        Notification::assertSentToTimes($organizer, GameRegistrationsDigest::class, 1);

        $this->travelTo(Carbon::parse('2026-12-02 20:00', 'Europe/Paris'));
        $this->artisan('games:send-registration-digests')->assertSuccessful();
        Notification::assertSentTo($organizer, GameRegistrationsDigest::class, fn (GameRegistrationsDigest $notification): bool => $notification->playerNames === ['Carol']);
    }

    public function test_emails_before_a_game_starting_within_the_hour(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Europe/Paris'));
        $organizer = User::factory()->create();
        $game = Game::factory()->organizedBy($organizer)
            ->startingAt(now()->addMinutes(45))
            ->create();
        $game->register(User::factory()->create());

        $this->artisan('games:send-registration-digests')->assertSuccessful();

        Notification::assertSentTo($organizer, GameRegistrationsDigest::class);
    }

    public function test_sends_nothing_to_an_organizer_who_does_not_want_it_but_counts_the_players_as_told(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 21:00', 'Europe/Paris'));
        $game = Game::factory()->for(User::factory()->wantsNoEmails(), 'organizer')->create();
        $game->register(User::factory()->create());

        $this->artisan('games:send-registration-digests')->assertSuccessful();

        Notification::assertNotSentTo($game->organizer, GameRegistrationsDigest::class);
        $this->assertSame(0, $game->players()->wherePivotNull('digest_sent_at')->whereKeyNot($game->organizer_id)->count());
    }

    public function test_names_the_players_who_left_after_being_named_but_not_those_never_named(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 20:00', 'Europe/Paris'));
        $organizer = User::factory()->create();
        $game = Game::factory()->organizedBy($organizer)->startingAt(now()->addDays(3))->create();
        $game->register($alice = User::factory()->create(['name' => 'Alice']));
        $this->artisan('games:send-registration-digests')->assertSuccessful();

        $game->register($bob = User::factory()->create(['name' => 'Bob']));
        $game->unregister($alice);
        $game->unregister($bob);
        $this->travelTo(Carbon::parse('2026-12-02 20:00', 'Europe/Paris'));
        $this->artisan('games:send-registration-digests')->assertSuccessful();

        Notification::assertSentTo($organizer, GameRegistrationsDigest::class, function (GameRegistrationsDigest $notification) use ($organizer): bool {
            $mail = $notification->toMail($organizer);

            return $notification->playerNames === []
                && $notification->leftNames === ['Alice']
                && $mail->subject === 'Changes among the players of your game “'.$notification->game->title.'”'
                && $mail->introLines[0] === 'Alice left your game.';
        });
        $this->assertSame(0, $game->departures()->count());
    }
}
