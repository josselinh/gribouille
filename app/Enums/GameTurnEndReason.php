<?php

namespace App\Enums;

/**
 * Why a turn ended (see `GamePlay::endTurn()`).
 */
enum GameTurnEndReason: string
{
    /** Every connected player found the word. */
    case AllGuessed = 'all_guessed';

    /** Its time ran out. */
    case TimeUp = 'time_up';

    /** The drawer left the room. */
    case DrawerLeft = 'drawer_left';

    /** The play ended during the turn. */
    case PlayEnded = 'play_ended';
}
