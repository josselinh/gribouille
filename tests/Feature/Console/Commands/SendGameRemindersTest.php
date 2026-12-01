<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Game;
use App\Models\User;
use App\Notifications\Games\GameReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendGameRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminds_once_the_day_before_the_players_who_asked(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addHours(23)->addMinutes(30))->create();
        $game->players()->attach($asked = User::factory()->create(), ['remind_day_before' => true]);
        $game->players()->attach($notAsked = User::factory()->create(), ['remind_hour_before' => true]);

        $this->artisan('games:send-reminders')->assertSuccessful();
        $this->artisan('games:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($asked, GameReminder::class, 1);
        Notification::assertSentTo($asked, GameReminder::class, fn (GameReminder $notification): bool => $notification->reminder === 'day');
        Notification::assertNotSentTo($notAsked, GameReminder::class);
    }

    public function test_reminds_the_hour_before_but_not_too_late_nor_for_a_cancelled_game(): void
    {
        Notification::fake();
        $soon = Game::factory()->startingAt(now()->addMinutes(50))->create();
        $tooLate = Game::factory()->startingAt(now()->addMinutes(20))->create();
        $cancelled = Game::factory()->startingAt(now()->addMinutes(50))->cancelled()->create();
        $player = User::factory()->create();
        foreach ([$soon, $tooLate, $cancelled] as $game) {
            $game->players()->attach($player, ['remind_hour_before' => true]);
        }

        $this->artisan('games:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($player, GameReminder::class, 1);
        Notification::assertSentTo($player, GameReminder::class, fn (GameReminder $notification): bool => $notification->game->is($soon)
            && $notification->reminder === 'hour');
    }
}
