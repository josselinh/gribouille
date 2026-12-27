<?php

namespace App\Enums;

/**
 * Final outcome of a Mimic round.
 */
enum GameMimicOutcome: string
{
    case InsidersWon = 'insiders_won';
    case MimicEscaped = 'mimic_escaped';
    case MimicGuessed = 'mimic_guessed';
    case MimicLeft = 'mimic_left';
}
