<?php

namespace App\Enums;

/**
 * Order of a list of games.
 */
enum GameSort: string
{
    /** By start; the soonest first by default when games to come are listed, the most recent first otherwise. */
    case Date = 'date';

    /** Most seats left first by default. */
    case SeatsLeft = 'seats_left';

    /** Most players registered first by default. */
    case Players = 'players';
}
