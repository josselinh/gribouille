<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Game;
use App\Models\User;
use App\Notifications\Games\GameOvertime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendGameOvertimeNoticesTest extends TestCase
{
    use RefreshDatabase;

    public function test_tells_the_organizer_once_that_their_game_went_past_its_estimated_end(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->subMinutes(61))->create();
        $game->players()->attach($player = User::factory()->create());

        $this->artisan('games:send-overtime-notices')->assertSuccessful();
        $this->artisan('games:send-overtime-notices')->assertSuccessful();

        Notification::assertSentToTimes($game->organizer, GameOvertime::class, 1);
        Notification::assertNotSentTo($player, GameOvertime::class);
    }

    public function test_tells_nothing_about_a_game_within_its_estimated_end_ended_or_cancelled(): void
    {
        Notification::fake();
        Game::factory()->ongoing()->create();
        Game::factory()->startingAt(now()->subMinutes(61))->create(['ended_at' => now()]);
        Game::factory()->startingAt(now()->subMinutes(61))->cancelled()->create();

        $this->artisan('games:send-overtime-notices')->assertSuccessful();

        Notification::assertNothingSent();
    }
}
