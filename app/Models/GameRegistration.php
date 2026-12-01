<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A user's registration for a game (`game_registrations`), with the reminders they asked for and when they were sent,
 * and whether the organizer's daily email already named them.
 *
 * @property bool $remind_day_before
 * @property bool $remind_hour_before
 * @property ?Carbon $day_reminder_sent_at
 * @property ?Carbon $hour_reminder_sent_at
 * @property ?Carbon $digest_sent_at
 * @property ?Carbon $created_at
 */
class GameRegistration extends Pivot
{
    protected $table = 'game_registrations';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'remind_day_before' => 'boolean',
            'remind_hour_before' => 'boolean',
            'day_reminder_sent_at' => 'datetime',
            'hour_reminder_sent_at' => 'datetime',
            'digest_sent_at' => 'datetime',
        ];
    }
}
