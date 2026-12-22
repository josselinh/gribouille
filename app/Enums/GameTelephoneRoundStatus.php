<?php

namespace App\Enums;

/**
 * Where a round of a Telephone play stands (see `GameTelephoneRound`).
 */
enum GameTelephoneRoundStatus: string
{
    /** Players are drawing or describing their assigned chain steps in parallel. */
    case Playing = 'playing';

    /** All steps finished: chains are being revealed together to the room. */
    case Revealing = 'revealing';

    /** Finished: kept for the end-of-game album gallery. */
    case Ended = 'ended';
}
