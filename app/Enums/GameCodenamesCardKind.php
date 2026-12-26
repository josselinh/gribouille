<?php

namespace App\Enums;

/**
 * Secret identity of a card on the Codenames board.
 */
enum GameCodenamesCardKind: string
{
    case TeamA = 'a';
    case TeamB = 'b';
    case Neutral = 'neutral';
    case Assassin = 'assassin';
}
