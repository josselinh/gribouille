<?php

namespace App\Enums;

/**
 * Whether a list shows the games to come (not over yet, ongoing included) or the past ones.
 */
enum GamePeriod: string
{
    case Upcoming = 'upcoming';

    case Past = 'past';
}
