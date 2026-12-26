<?php

namespace App\Enums;

/**
 * Status of a guess submitted by the guessing players in Intercept mode.
 */
enum GameInterceptGuessStatus: string
{
    case Proposed = 'proposed';
    case Validating = 'validating';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
