<?php

namespace App\Enums;

/**
 * Size of a game by its number of seats: small (up to 6 players), medium (7 to 12) or large (13 and more).
 */
enum GameSize: string
{
    case Small = 'small';

    case Medium = 'medium';

    case Large = 'large';

    /**
     * The fewest and the most seats of the size, both included.
     *
     * @return array{int, int}
     */
    public function capacities(): array
    {
        return match ($this) {
            self::Small => [1, 6],
            self::Medium => [7, 12],
            self::Large => [13, PHP_INT_MAX],
        };
    }
}
