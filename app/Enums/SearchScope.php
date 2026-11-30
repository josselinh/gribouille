<?php

namespace App\Enums;

/**
 * Which of the groups or collections the current user can see a search returns (the Explorer's "Afficher").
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
     * Sorts offered with this scope: the date of the favorite or of the sharing only makes sense in the list
     * of the favorites or of the items shared with the user.
     *
     * @return list<SearchSort>
     */
    public function sorts(): array
    {
        return array_values(array_filter(
            SearchSort::cases(),
            fn (SearchSort $sort): bool => match ($sort) {
                SearchSort::Favorited => $this === self::Favorites,
                SearchSort::Shared => $this === self::Shared,
                default => true,
            },
        ));
    }
}
