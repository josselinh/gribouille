<?php

namespace App\Enums;

/**
 * How clues are revealed to the guessers in Intercept mode.
 */
enum GameInterceptClueRevealMode: string
{
    /** All selected clues are revealed at once before the first guess. */
    case All = 'all';

    /** Clues are revealed one by one in the attacking team's chosen order. */
    case OneByOne = 'one_by_one';
}
