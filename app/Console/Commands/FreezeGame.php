<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('games:freeze {game : The ID of the game} {--unfreeze : Unfreeze the game instead of freezing it}')]
#[Description('Freeze or unfreeze the timer of a game room without blocking play')]
class FreezeGame extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $gameId = (string) $this->argument('game');
        $game = Game::query()->with('play')->find($gameId);

        if ($game === null) {
            $this->error("Game [{$gameId}] not found.");

            return self::FAILURE;
        }

        $play = $game->play;

        if ($play === null) {
            $this->error("Game [{$gameId}] has no play room.");

            return self::FAILURE;
        }

        if ($this->option('unfreeze')) {
            if (! $play->unfreeze()) {
                $this->warn("Game [{$gameId}] is not frozen.");

                return self::FAILURE;
            }

            $this->info("Game [{$gameId}] has been unfrozen.");

            return self::SUCCESS;
        }

        if ($play->isEnded()) {
            $this->error("Game [{$gameId}] has already ended.");

            return self::FAILURE;
        }

        if (! $play->freeze()) {
            $this->warn("Game [{$gameId}] is already frozen.");

            return self::FAILURE;
        }

        $this->info("Game [{$gameId}] has been frozen. Run with --unfreeze to resume the timer.");

        return self::SUCCESS;
    }
}
