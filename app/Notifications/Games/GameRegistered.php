<?php

namespace App\Notifications\Games;

use App\Enums\AppNotificationType;
use App\Models\Game;
use App\Models\User;
use App\Notifications\Concerns\AboutGame;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the organizer of a game, in the app only, that someone registered for it; the emails group the registrations
 * of a day (see `SendGameRegistrationDigests`).
 *
 * Dropped when the game or the player was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameRegistered extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game, public User $player) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels(false);
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameRegistered;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [...self::gameData($this->game), 'actor_id' => $this->player->getKey()];
    }
}
