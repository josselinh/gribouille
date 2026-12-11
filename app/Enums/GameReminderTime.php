<?php

namespace App\Enums;

/**
 * The single reminder a player asks for before a game (`game_registrations.reminder`, none when null), sent by
 * `SendGameReminders`.
 */
enum GameReminderTime: string
{
    /** In the hour before it starts in 24 hours. */
    case Day = 'day';

    /** In the quarter of an hour before it starts within the hour: the default. */
    case Hour = 'hour';
}
