<?php

namespace App\Enums;

/**
 * Order of a list of games (`sort`), each game of a same value then by date and id.
 */
enum GameSort: string
{
    /** By start; its default direction depends on the states listed (see `ListGamesRequest::direction()`). */
    case Date = 'date';

    /** Most seats taken first by default. */
    case Players = 'players';

    /** Alphabetical order by default. */
    case Title = 'title';
}
