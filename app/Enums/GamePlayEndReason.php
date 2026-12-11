<?php

namespace App\Enums;

/**
 * Why the play of a room ended (see `GamePlay::end()`).
 */
enum GamePlayEndReason: string
{
    /** The organizer ended it. */
    case Organizer = 'organizer';

    /** Once the estimated end of the game passed, its room was deserted for a while (`GamePlay::DESERTED_MINUTES`). */
    case Deserted = 'deserted';

    /** The game had been past its estimated end for too long (`Game::AUTOMATIC_END_HOURS_AFTER`). */
    case TimeLimit = 'time_limit';
}
