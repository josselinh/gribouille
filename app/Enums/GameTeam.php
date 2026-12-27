<?php

namespace App\Enums;

/**
 * The two teams in team-based game modes such as Intercept.
 */
enum GameTeam: string
{
    case A = 'a';
    case B = 'b';

    public function opponent(): self
    {
        return match ($this) {
            self::A => self::B,
            self::B => self::A,
        };
    }
}
