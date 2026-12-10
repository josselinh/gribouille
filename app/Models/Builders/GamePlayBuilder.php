<?php

namespace App\Models\Builders;

use App\Enums\GamePlayStatus;
use App\Models\GamePlay;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<GamePlay>
 */
class GamePlayBuilder extends Builder
{
    /**
     * Keeps the rooms still open: waiting for the play, or playing.
     */
    public function unfinished(): static
    {
        return $this->where($this->qualifyColumn('status'), '!=', GamePlayStatus::Ended->value);
    }
}
