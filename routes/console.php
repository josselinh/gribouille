<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Games: the reminders the players asked for, the daily email of the registrations to the organizers, and the notice to
 * the organizers of the games going past their estimated end. They need
 * the scheduler to run every minute in production (`php artisan schedule:run`). A short overlap lock (5 minutes
 * instead of the 24-hour default) prevents a killed run from stalling the commands all day.
 */
Schedule::command('games:send-reminders')->everyMinute()->withoutOverlapping(5);
Schedule::command('games:send-overtime-notices')->everyMinute()->withoutOverlapping(5);
Schedule::command('games:send-registration-digests')->everyFifteenMinutes()->withoutOverlapping(5);

/*
 * Rooms of the games played on Gribouille: opened a little after the start when their organizer did not, their plays
 * moved on (the delayed jobs and the players' devices usually do it first); the drawings of deleted games removed.
 */
Schedule::command('games:manage-rooms')->everyMinute()->withoutOverlapping(5);
Schedule::command('games:prune-drawings')->daily();
