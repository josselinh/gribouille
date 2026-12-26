<?php

namespace App\Enums;

/**
 * Private chat scopes during an Intercept round.
 */
enum GameInterceptChatScope: string
{
    case AttackingGivers = 'attacking_givers';
    case Defending = 'defending';
    case Guessers = 'guessers';
}
