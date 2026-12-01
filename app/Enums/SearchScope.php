<?php

namespace App\Enums;

/**
 * Which of the groups or collections the current user can see a search returns (the Explorer's "Show").
 */
enum SearchScope: string
{
    /** Everything the user can see. */
    case All = 'all';

    /** Created by other users. */
    case Others = 'others';

    /** Created by the user. */
    case Mine = 'mine';

    /** In the user's favorites. */
    case Favorites = 'favorites';

    /** Shared with the user: they are a member of it. */
    case Shared = 'shared';

    /**
     * Sort used when none is given: the most recently favorited or shared first in those lists, the most
     * recently updated otherwise.
     */
    public function defaultSort(): SearchSort
    {
        return match ($this) {
            self::Favorites => SearchSort::Favorited,
            self::Shared => SearchSort::Shared,
            self::All, self::Others, self::Mine => SearchSort::Recent,
        };
    }

    /**
     * Sorts offered with this scope: the favorites and the items shared with the user are sorted by the date they
     * became so, by update or by name; the other lists by update, popularity, size or name.
     *
     * @return list<SearchSort>
     */
    public function sorts(): array
    {
        return match ($this) {
            self::Favorites => [SearchSort::Favorited, SearchSort::Recent, SearchSort::Name],
            self::Shared => [SearchSort::Shared, SearchSort::Recent, SearchSort::Name],
            self::All, self::Others, self::Mine => [SearchSort::Recent, SearchSort::Popular, SearchSort::Largest, SearchSort::Name],
        };
    }
}
