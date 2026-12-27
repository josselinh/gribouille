<?php

namespace App\Enums;

/**
 * Secret identity of a card on the Spygrid board.
 */
enum GameSpygridCardKind: string
{
    case TeamA = 'a';
    case TeamB = 'b';
    case Neutral = 'neutral';
    case Assassin = 'assassin';
}
