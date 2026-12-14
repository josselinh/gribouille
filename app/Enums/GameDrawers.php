<?php

namespace App\Enums;

/**
 * Who draws in the game's turns, used to filter games in "Find a game" (`FiltersGames`).
 */
enum GameDrawers: string
{
    case Everyone = 'everyone';

    case Organizer = 'organizer';
}
