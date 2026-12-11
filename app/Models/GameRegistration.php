<?php

namespace App\Models;

use App\Enums\GameReminderTime;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A user's registration for a game (`game_registrations`), with the reminder they asked for and when it was sent, and
 * whether the organizer's daily email already named them.
 *
 * @property ?GameReminderTime $reminder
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
            'reminder' => GameReminderTime::class,
            'day_reminder_sent_at' => 'datetime',
            'hour_reminder_sent_at' => 'datetime',
            'digest_sent_at' => 'datetime',
        ];
    }
}
