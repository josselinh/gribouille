<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Games: the reminders the players asked for, and the daily email of the registrations to the organizers. They need
 * the scheduler to run every minute in production (`php artisan schedule:run`).
 */
Schedule::command('games:send-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('games:send-registration-digests')->everyFifteenMinutes()->withoutOverlapping();
