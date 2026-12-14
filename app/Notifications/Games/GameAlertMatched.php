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
 * Tells a user that a new upcoming game matches one or more of their saved game alerts,
 * shown in the app and emailed when `EmailNotification::GameAlerts` is enabled.
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameAlertMatched extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameAlerts));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameAlertMatched;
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
        $replacements = ['name' => $this->game->title, 'date' => $this->game->formattedStart()];

        return (new MailMessage)
            ->subject(__('games.mail.alert_matched.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.alert_matched.line', $replacements))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
