<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Opens the rooms of the games played on Gribouille that their organizer did not open a little after the start, and
 * applies what is due in the open ones (launching their play, ending it, a turn whose deadline no device reported: see
 * `GamePlay::progress()`). Runs every minute (`routes/console.php`).
 */
#[Signature('games:manage-rooms')]
#[Description('Open the rooms of the games played on Gribouille and move their plays on')]
class ManageGameRooms extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        Game::query()->awaitingTheirRoom()->each(fn (Game $game): GamePlay => GamePlay::open($game));
        GamePlay::query()->unfinished()->each(fn (GamePlay $play) => $play->progress());

        return self::SUCCESS;
    }
}
