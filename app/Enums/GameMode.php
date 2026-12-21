<?php

namespace App\Enums;

/**
 * The game mode played in a Gribouille room (`GameLocation::Gribouille`).
 */
enum GameMode: string
{
    /** Players take turns drawing a word while the others guess it in the chat. */
    case Guessing = 'guessing';

    /** Draw-and-describe telephone chains played in parallel, then revealed together. */
    case Telephone = 'telephone';

    public function minPlayers(): int
    {
        return match ($this) {
            self::Guessing => 2,
            self::Telephone => 3,
        };
    }

    public function hasScores(): bool
    {
        return $this === self::Guessing;
    }
}
