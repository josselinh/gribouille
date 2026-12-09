<?php

namespace App\Jobs;

use App\Models\GamePlay;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Applies what is due in a play once a deadline of its current turn passed (see `GamePlay::progress()`): dispatched,
 * delayed, for each one. Does nothing when the players' devices already did it. Dispatched at the end of the delay
 * given to a player who left the room, it also tells the room who is still there.
 */
#[DeleteWhenMissingModels]
class AdvanceGamePlay implements ShouldQueue
{
    use Queueable;

    public function __construct(public GamePlay $gamePlay, public bool $announcesPresence = false)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $this->gamePlay->progress(announces: $this->announcesPresence);
    }
}
