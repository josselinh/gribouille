<?php

namespace App\Enums;

/**
 * Thumbs-up or thumbs-down vote cast during a Telephone reveal slide.
 */
enum GameTelephoneVoteValue: string
{
    case Up = 'up';

    case Down = 'down';
}
