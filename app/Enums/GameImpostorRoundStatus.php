<?php

namespace App\Enums;

/**
 * Where a round of an Impostor play stands (see `GameImpostorRound`).
 */
enum GameImpostorRoundStatus: string
{
    /** Players take turns adding one continuous stroke to the shared canvas. */
    case Drawing = 'drawing';

    /** Drawing finished: players discuss and secretly vote for the impostor. */
    case Voting = 'voting';

    /** The impostor was caught by the vote and gets one last chance to guess the word. */
    case Guessing = 'guessing';

    /** Outcome, votes, secret word, and impostor identity are revealed to everyone. */
    case Revealing = 'revealing';

    /** Finished: kept for the end-of-game gallery. */
    case Ended = 'ended';
}
