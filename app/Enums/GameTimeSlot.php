<?php

namespace App\Enums;

/**
 * Part of the day a game starts in, on the viewer's clock: the night from midnight, the morning from 6:00, the
 * afternoon from 12:00 and the evening from 18:00.
 */
enum GameTimeSlot: string
{
    case Night = 'night';

    case Morning = 'morning';

    case Afternoon = 'afternoon';

    case Evening = 'evening';

    /**
     * The hours the slot starts from (included) and ends at (excluded).
     *
     * @return array{int, int}
     */
    public function hours(): array
    {
        return match ($this) {
            self::Night => [0, 6],
            self::Morning => [6, 12],
            self::Afternoon => [12, 18],
            self::Evening => [18, 24],
        };
    }
}
