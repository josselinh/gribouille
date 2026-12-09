<?php

namespace App\Jobs;

use App\Models\GamePlay;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Applies what is due in a play once a deadline of its current turn passed (see `GamePlay::progress()`): dispatched,
 * delayed, for each one. Does nothing when the players' devices already did it.
 */
#[DeleteWhenMissingModels]
class AdvanceGamePlay implements ShouldQueue
{
    use Queueable;

    public function __construct(public GamePlay $gamePlay)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $this->gamePlay->progress();
    }
}
