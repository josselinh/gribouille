<?php

namespace App\Enums;

/**
 * The game mode played in a Gribouille room.
 */
enum GameMode: string
{
    /** Players take turns drawing a word while the others guess it in the chat. */
    case Guessing = 'guessing';

    /** Draw-and-describe telephone chains played in parallel, then revealed together. */
    case Telephone = 'telephone';

    /** Everyone draws one stroke per turn on a shared canvas while one impostor bluffs. */
    case Impostor = 'impostor';

    /** Two teams compete: clue-givers guide guessers while opponents try to intercept the clues. */
    case Intercept = 'intercept';

    /** Everyone sees a word grid and gives one clue while a secret mimic bluffs. */
    case Mimic = 'mimic';

    /** Two teams race to identify their secret agents from one-word spymaster clues. */
    case Spygrid = 'spygrid';

    public function minPlayers(): int
    {
        return match ($this) {
            self::Guessing => 2,
            self::Telephone => 3,
            self::Impostor => 3,
            self::Intercept => 4,
            self::Mimic => 3,
            self::Spygrid => 4,
        };
    }

    public function hasScores(): bool
    {
        return $this !== self::Telephone;
    }
}
