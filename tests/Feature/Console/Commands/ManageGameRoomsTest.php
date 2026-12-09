<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\GamePlayEndReason;
use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageGameRoomsTest extends TestCase
{
    use RefreshDatabase;

    public function test_opens_the_rooms_of_the_games_played_on_gribouille_a_little_after_their_start(): void
    {
        $due = Game::factory()->onGribouille()->startingAt(now()->subMinutes(GamePlay::AUTOMATIC_START_MINUTES_AFTER))->create();
        $notYet = Game::factory()->onGribouille()->startingAt(now()->subMinutes(GamePlay::AUTOMATIC_START_MINUTES_AFTER - 1))->create();
        $onSkribbl = Game::factory()->ongoing()->create();
        $cancelled = Game::factory()->onGribouille()->ongoing()->cancelled()->create();

        $this->artisan('games:manage-rooms')->assertSuccessful();

        $this->assertTrue($due->play()->exists());
        $this->assertFalse($notYet->play()->exists());
        $this->assertFalse($onSkribbl->play()->exists());
        $this->assertFalse($cancelled->play()->exists());
    }

    public function test_ends_the_plays_that_are_due_to_end(): void
    {
        $play = GamePlay::factory()->for(Game::factory()->onGribouille()->past())->create();

        $this->artisan('games:manage-rooms')->assertSuccessful();

        $this->assertSame(GamePlayEndReason::TimeLimit, $play->fresh()->end_reason);
    }
}
