<?php

namespace App\Console\Commands;

use App\Models\GamePlay;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Applies what is due in the open rooms of the games played on Gribouille (a turn whose deadline no device reported:
 * see `GamePlay::progress()`). Runs every minute (`routes/console.php`).
 */
#[Signature('games:manage-rooms')]
#[Description('Move the plays of open game rooms on')]
class ManageGameRooms extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        GamePlay::query()->unfinished()->each(fn (GamePlay $play) => $play->progress());

        return self::SUCCESS;
    }
}
