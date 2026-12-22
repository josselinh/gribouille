<?php

namespace App\Enums;

/**
 * Where a turn of a guessing play stands (see `GameGuessingTurn`).
 */
enum GameGuessingTurnStatus: string
{
    /** The drawer picks the word among those offered. */
    case Choosing = 'choosing';

    /** The drawer draws, the others guess. */
    case Drawing = 'drawing';

    /** Over: the word is shown to everyone until the next turn. */
    case Ended = 'ended';
}
