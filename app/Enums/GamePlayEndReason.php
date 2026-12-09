<?php

namespace App\Enums;

/**
 * Why the play of a room ended (see `GamePlay::end()`).
 */
enum GamePlayEndReason: string
{
    /** The organizer ended it. */
    case Organizer = 'organizer';

    /** The organizer was absent once the game had been over for a while (`GamePlay::ENDS_WITHOUT_ORGANIZER_HOURS_AFTER`). */
    case OrganizerAbsent = 'organizer_absent';

    /** The game had been over for too long (`GamePlay::MAX_HOURS_AFTER`). */
    case TimeLimit = 'time_limit';

    /** A single player, or none, was left connected for too long (`GamePlay::ALONE_MINUTES`). */
    case Alone = 'alone';
}
