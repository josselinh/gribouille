<?php

namespace App\Notifications\Games;

use App\Enums\AppNotificationType;
use App\Enums\EmailNotification;
use App\Models\Game;
use App\Notifications\Concerns\AboutGame;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the players of a game that its organizer published (or changed) the link of the room. The link itself is only
 * shown on the page of the game, to the players who can still see it.
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameLinkPublished extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameLinkPublished));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameLinkPublished;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [...self::gameData($this->game), 'actor_id' => $this->game->organizer_id];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = ['name' => $this->game->resource()->name, 'date' => $this->game->formattedStart()];

        return (new MailMessage)
            ->subject(__('games.mail.link_published.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.link_published.line', $replacements))
            ->action(__('games.mail.link_published.action'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
