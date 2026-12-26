<?php

namespace App\Enums;

/**
 * Lifecycle status of a Codenames round.
 */
enum GameCodenamesRoundStatus: string
{
    case GivingClue = 'giving_clue';
    case Guessing = 'guessing';
    case Revealing = 'revealing';
    case Ended = 'ended';
}
