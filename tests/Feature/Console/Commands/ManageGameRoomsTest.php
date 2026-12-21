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

    public function test_opens_the_rooms_of_the_games_shortly_before_their_start(): void
    {
        $due = Game::factory()->startingAt(now()->addMinutes(GamePlay::OPENS_MINUTES_BEFORE))->create();
        $notYet = Game::factory()->startingAt(now()->addMinutes(GamePlay::OPENS_MINUTES_BEFORE + 1))->create();
        $cancelled = Game::factory()->ongoing()->cancelled()->create();

        $this->artisan('games:manage-rooms')->assertSuccessful();

        $this->assertTrue($due->play()->exists());
        $this->assertFalse($notYet->play()->exists());
        $this->assertFalse($cancelled->play()->exists());
    }

    public function test_ends_the_plays_that_are_due_to_end(): void
    {
        $play = GamePlay::factory()->for(Game::factory()->onGribouille()->past())->create();

        $this->artisan('games:manage-rooms')->assertSuccessful();

        $this->assertSame(GamePlayEndReason::TimeLimit, $play->fresh()->end_reason);
    }
}
