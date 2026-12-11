<?php

namespace App\Notifications\Games;

use App\Enums\AppNotificationType;
use App\Models\Game;
use App\Notifications\Concerns\AboutGame;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the players of a game played on Gribouille, its organizer included, that its play is over and its ranking and
 * gallery are on the page of the game (`GamePlay::end()`): in the app only.
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameResults extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels(false);
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameResults;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return self::gameData($this->game);
    }
}
