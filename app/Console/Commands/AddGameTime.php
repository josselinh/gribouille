<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('games:add-time {game : The ID of the game} {seconds : Number of seconds to add to the current turn}')]
#[Description('Add time to the current turn of a game room')]
class AddGameTime extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $gameId = (string) $this->argument('game');
        $seconds = (int) $this->argument('seconds');

        if ($seconds <= 0) {
            $this->error('Seconds must be a positive integer.');

            return self::FAILURE;
        }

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

        if ($play->isEnded()) {
            $this->error("Game [{$gameId}] has already ended.");

            return self::FAILURE;
        }

        if (! $play->addTime($seconds)) {
            $this->warn("Could not add time to game [{$gameId}].");

            return self::FAILURE;
        }

        $this->info("Added {$seconds} second(s) to game [{$gameId}].");

        return self::SUCCESS;
    }
}
