<?php

namespace App\Enums;

/**
 * Where a game stands, computed from its dates and states (see `Game::status()`).
 */
enum GameStatus: string
{
    /** Not started yet: players register until it ends, while seats are left. */
    case Upcoming = 'upcoming';

    /** Started and not over: players may still join it. */
    case Ongoing = 'ongoing';

    /** Over. */
    case Past = 'past';

    /** Cancelled by its organizer, possibly to be replaced by another game (rescheduled). */
    case Cancelled = 'cancelled';

    /**
     * Its organizer can no longer see the group or collection, or that item can no longer have games (private and
     * closed to contributions): nobody registers and no link is published until the situation is restored.
     */
    case Suspended = 'suspended';
}
