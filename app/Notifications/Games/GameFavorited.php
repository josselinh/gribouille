<?php

namespace App\Notifications\Games;

use App\Enums\AppNotificationType;
use App\Enums\EmailNotification;
use App\Models\Game;
use App\Models\User;
use App\Notifications\Concerns\AboutGame;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the organizer of a game that someone added it to their favorites (once a day at most per user, see
 * `Favoritable`).
 *
 * Dropped when the game or one of the users was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameFavorited extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game, public User $favoritedBy) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameFavorited));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameFavorited;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [...self::gameData($this->game), 'actor_id' => $this->favoritedBy->getKey()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = ['user' => $this->favoritedBy->name, 'name' => $this->game->resource()->name, 'date' => $this->game->formattedStart()];

        return (new MailMessage)
            ->subject(__('games.mail.favorited.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.favorited.line', $replacements))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
