<?php

namespace App\Enums;

/**
 * Final outcome of a Chameleon round.
 */
enum GameChameleonOutcome: string
{
    case InsidersWon = 'insiders_won';
    case ChameleonEscaped = 'chameleon_escaped';
    case ChameleonGuessed = 'chameleon_guessed';
    case ChameleonLeft = 'chameleon_left';
}
