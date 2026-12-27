<?php

namespace App\Enums;

/**
 * Lifecycle status of a Mimic round.
 */
enum GameMimicRoundStatus: string
{
    case GivingClues = 'giving_clues';
    case Voting = 'voting';
    case Guessing = 'guessing';
    case Revealing = 'revealing';
    case Ended = 'ended';
}
