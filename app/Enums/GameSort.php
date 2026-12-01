<?php

namespace App\Enums;

/**
 * Order of the games listed by a search.
 */
enum GameSort: string
{
    /** By date: the soonest first among the games to come, the most recent first among the past ones by default. */
    case Date = 'date';

    /** By number of seats left, the most first by default. */
    case Seats = 'seats';

    /**
     * Direction used when none is given.
     */
    public function defaultDirection(GamePeriod $period): SortDirection
    {
        return match (true) {
            $this === self::Date && $period === GamePeriod::Upcoming => SortDirection::Asc,
            default => SortDirection::Desc,
        };
    }
}
