<?php

namespace App\Enums;

/**
 * Lifecycle status of a Spygrid round.
 */
enum GameSpygridRoundStatus: string
{
    case GivingClue = 'giving_clue';
    case Guessing = 'guessing';
    case Revealing = 'revealing';
    case Ended = 'ended';
}
