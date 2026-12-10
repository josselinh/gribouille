<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneGameDrawingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_deletes_the_drawings_of_the_games_that_no_longer_exist(): void
    {
        Storage::fake('local');
        $game = Game::factory()->onGribouille()->create();
        $deletedGameId = (string) Str::uuid();
        Storage::disk('local')->put("game-drawings/{$game->id}/turn.webp", 'kept');
        Storage::disk('local')->put("game-drawings/{$deletedGameId}/turn.webp", 'deleted');

        $this->artisan('games:prune-drawings')->assertSuccessful();

        Storage::disk('local')->assertExists("game-drawings/{$game->id}/turn.webp");
        Storage::disk('local')->assertMissing("game-drawings/{$deletedGameId}");
    }
}
