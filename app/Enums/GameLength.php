<?php

namespace App\Enums;

/**
 * Length of a game: short (under an hour), medium (an hour to an hour and a half) or long (two hours and more).
 */
enum GameLength: string
{
    case Short = 'short';

    case Medium = 'medium';

    case Long = 'long';

    /**
     * The shortest (included) and the longest (excluded) durations of the length, in minutes.
     *
     * @return array{int, int}
     */
    public function minutes(): array
    {
        return match ($this) {
            self::Short => [0, 60],
            self::Medium => [60, 120],
            self::Long => [120, PHP_INT_MAX],
        };
    }
}
