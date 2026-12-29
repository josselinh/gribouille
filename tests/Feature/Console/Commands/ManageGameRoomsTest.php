<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageGameRoomsTest extends TestCase
{
    use RefreshDatabase;

    public function test_does_not_open_rooms_automatically(): void
    {
        $due = Game::factory()->startingAt(now()->addMinutes(GamePlay::OPENS_MINUTES_BEFORE))->create();
        $started = Game::factory()->startingAt(now()->subMinutes(5))->create();

        $this->artisan('games:manage-rooms')->assertSuccessful();

        $this->assertFalse($due->play()->exists());
        $this->assertFalse($started->play()->exists());
    }

    public function test_does_not_end_plays_automatically(): void
    {
        $play = GamePlay::factory()->for(Game::factory()->onGribouille()->startingAt(now()->subHours(10)))->create();

        $this->artisan('games:manage-rooms')->assertSuccessful();

        $play->refresh();
        $this->assertFalse($play->isEnded());
        $this->assertNull($play->end_reason);
    }
}
