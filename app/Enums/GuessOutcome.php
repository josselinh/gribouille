<?php

namespace App\Enums;

/**
 * What became of a message sent in the room (see `GamePlay::say()`).
 */
enum GuessOutcome: string
{
    /** It was the word: the player scores, and the message is not shown. */
    case Correct = 'correct';

    /** One letter off the word: only its author is told, and the message is not shown. */
    case Close = 'close';

    /** Shown to everyone in the room's chat. */
    case Sent = 'sent';

    /** Not shown, as it would give the word away (sent by the drawer or a player who found it). */
    case Withheld = 'withheld';

    /**
     * Shown to its author only, as if sent: while the play is paused, a message that would be a guess (the word, or one
     * letter off) is neither counted nor shown to the others, without telling its author why.
     */
    case Hidden = 'hidden';
}
