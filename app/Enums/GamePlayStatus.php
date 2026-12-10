<?php

namespace App\Enums;

/**
 * Where the play of a game's room stands (see `GamePlay`).
 */
enum GamePlayStatus: string
{
    /** The room is open: the players gather until the play is launched. */
    case Lobby = 'lobby';

    /** The players take turns drawing and guessing. */
    case Playing = 'playing';

    /** Over: the room is closed, its ranking and gallery kept. */
    case Ended = 'ended';
}
