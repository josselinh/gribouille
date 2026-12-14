<?php

namespace App\Jobs;

use App\Models\Game;
use App\Models\GameAlert;
use App\Models\User;
use App\Notifications\Games\GameAlertMatched;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Finds every active alert matching a newly planned, rescheduled or newly public upcoming game,
 * and notifies each matching user at most once across their matching alerts.
 */
#[DeleteWhenMissingModels]
class NotifyGameAlerts implements ShouldQueue
{
    use Queueable;

    public function __construct(public Game $game) {}

    public function handle(): void
    {
        if ($this->game->cancelled_at !== null || ! $this->game->scheduled_at->isFuture()) {
            return;
        }

        /** @var array<string, User> $recipients */
        $recipients = [];
        $matchedAlertIds = [];

        GameAlert::query()
            ->where('language', $this->game->language->value)
            ->where('is_active', true)
            ->where('user_id', '!=', $this->game->organizer_id)
            ->with('user')
            ->chunkById(100, function ($alerts) use (&$recipients, &$matchedAlertIds): void {
                foreach ($alerts as $alert) {
                    if ($alert->user === null || ! $alert->matchesGame($this->game)) {
                        continue;
                    }

                    $matchedAlertIds[] = $alert->getKey();
                    $recipients[$alert->user_id] = $alert->user;
                }
            });

        if ($matchedAlertIds !== []) {
            GameAlert::query()->whereKey($matchedAlertIds)->update(['last_matched_at' => now()]);
        }

        foreach ($recipients as $user) {
            $user->notify(new GameAlertMatched($this->game));
        }
    }
}
