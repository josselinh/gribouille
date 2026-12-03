<?php

namespace App\Enums;

/**
 * Which games a list keeps by the user's part in them (`involvement`): every game, those they are registered
 * for as a player (not those they organize), or those they organize.
 */
enum GameInvolvement: string
{
    case All = 'all';

    case Registered = 'registered';

    case Organized = 'organized';
}
