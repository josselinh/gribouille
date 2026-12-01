<?php

namespace App\Enums;

/**
 * Which of the games the current user can see a search returns (the Explorer's "Show" for games).
 */
enum GameScope: string
{
    /** Every game the user can see that is neither cancelled nor suspended. */
    case All = 'all';

    /** Organized by the user, whatever their state. */
    case Organized = 'organized';

    /** The user is registered for them (organizer included), whatever their state. */
    case Registered = 'registered';

    /**
     * Whether the scope lists the games of the user only, which also shows the cancelled and suspended ones.
     */
    public function isPersonal(): bool
    {
        return $this !== self::All;
    }
}
