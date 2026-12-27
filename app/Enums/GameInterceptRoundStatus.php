<?php

namespace App\Enums;

/**
 * Lifecycle status of an Intercept round.
 */
enum GameInterceptRoundStatus: string
{
    case ChoosingWord = 'choosing_word';
    case WritingClues = 'writing_clues';
    case ComparingClues = 'comparing_clues';
    case Guessing = 'guessing';
    case RoundSummary = 'round_summary';
    case Ended = 'ended';
}
