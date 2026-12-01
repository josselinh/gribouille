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
 * Reminds a player that a game starts the next day (`day`) or within the hour (`hour`), as they asked when registering
 * (see `SendGameReminders`).
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameReminder extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    /**
     * @param  'day'|'hour'  $reminder
     */
    public function __construct(public Game $game, public string $reminder) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameReminders));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameReminder;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [...self::gameData($this->game), 'actor_id' => $this->game->organizer_id, 'reminder' => $this->reminder];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = ['name' => $this->game->resource()->name, 'date' => $this->game->formattedStart()];

        return (new MailMessage)
            ->subject(__("games.mail.reminder.{$this->reminder}.subject", $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__("games.mail.reminder.{$this->reminder}.line", $replacements))
            ->line(__('games.mail.reminder.link'))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
