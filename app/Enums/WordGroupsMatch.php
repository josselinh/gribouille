<?php

namespace App\Enums;

/**
 * How the games filtered by groups take them: each of the groups, or at least one of them.
 */
enum WordGroupsMatch: string
{
    case All = 'all';

    case Any = 'any';
}
