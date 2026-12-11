<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Notifications\Games\GameReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sends the reminder each player asked for (`game_registrations.reminder`): the day before a game (in the hour before it
 * starts in 24 hours) or the hour before (in the quarter of an hour before it starts within the hour), once. A reminder
 * asked for too late (the SPA does not offer it) is never sent. Also, elsewhere than on Gribouille (whose room tells
 * them when it opens), the link published coming to the players, and the link still missing shortly before the start
 * to the organizer (Game::LINK_MISSING_MINUTES_BEFORE). Runs every minute (`routes/console.php`).
 */
#[Signature('games:send-reminders')]
#[Description('Remind the players of the games starting tomorrow or within the hour')]
class SendGameReminders extends Command
{
    /**
     * For each reminder: how long before the start it is sent, and how long it can still be sent after that.
     *
     * @var array<'day'|'hour', array{minutes_before: int, window_minutes: int}>
     */
    private const array REMINDERS = [
        'day' => ['minutes_before' => 24 * 60, 'window_minutes' => 60],
        'hour' => ['minutes_before' => 60, 'window_minutes' => 15],
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sent = 0;
        foreach (self::REMINDERS as $reminder => ['minutes_before' => $minutesBefore, 'window_minutes' => $windowMinutes]) {
            $games = Game::query()
                ->startingBetween(now()->addMinutes($minutesBefore - $windowMinutes), now()->addMinutes($minutesBefore))
                ->get();

            foreach ($games as $game) {
                $players = $game->players()
                    ->wherePivot('reminder', $reminder)
                    ->wherePivotNull("{$reminder}_reminder_sent_at")
                    ->get();
                foreach ($players as $player) {
                    $game->players()->updateExistingPivot($player->getKey(), ["{$reminder}_reminder_sent_at" => now()]);
                    if ($game->isVisibleTo($player)) {
                        $player->notify(new GameReminder($game, $reminder));
                        $sent++;
                    }
                }
            }
        }

        Game::query()->dueToRemindTheirLink()->each(fn (Game $game) => $game->remindOpening());
        Game::query()->missingTheirLink()->with('organizer')->each(fn (Game $game) => $game->notifyMissingLink());

        $this->info(__('games.command.reminders_sent', ['count' => $sent]));

        return self::SUCCESS;
    }
}
