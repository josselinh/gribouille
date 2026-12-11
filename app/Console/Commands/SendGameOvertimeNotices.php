<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Notifications\Games\GameOvertime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tells the organizers of the games going past their estimated end, still to be played, that they end them once over,
 * each once (again after a new estimated end). Runs every minute (`routes/console.php`).
 */
#[Signature('games:send-overtime-notices')]
#[Description('Tell the organizers of the games going past their estimated end')]
class SendGameOvertimeNotices extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $games = Game::query()->goingPastTheirEnd()->with('organizer')->get();
        foreach ($games as $game) {
            $game->forceFill(['overtime_notified_at' => now()])->save();
            $game->organizer->notify(new GameOvertime($game));
        }

        $this->info(__('games.command.overtime_notices_sent', ['count' => $games->count()]));

        return self::SUCCESS;
    }
}
