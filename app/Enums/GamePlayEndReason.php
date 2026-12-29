<?php

namespace App\Enums;

/**
 * Why the play of a room ended (see `GamePlay::end()`).
 */
enum GamePlayEndReason: string
{
    /** The organizer ended it. */
    case Organizer = 'organizer';

    /** Legacy: the room was deserted after the estimated end of the game (no longer triggered). */
    case Deserted = 'deserted';

    /** Legacy: the game was past its estimated end for too long (no longer triggered). */
    case TimeLimit = 'time_limit';
}
