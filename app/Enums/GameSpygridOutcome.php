<?php

namespace App\Enums;

/**
 * Final outcome of a Spygrid round.
 */
enum GameSpygridOutcome: string
{
    case TeamAFoundAll = 'team_a_found_all';
    case TeamBFoundAll = 'team_b_found_all';
    case TeamAHitAssassin = 'team_a_hit_assassin';
    case TeamBHitAssassin = 'team_b_hit_assassin';
}
