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
 * Tells the organizer of a game that it went past its estimated end: it stays ongoing until they end it from its page,
 * or until it ends by itself (`Game::AUTOMATIC_END_HOURS_AFTER`).
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameOvertime extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameOrganizing));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameOvertime;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return self::gameData($this->game);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = [
            'name' => $this->game->title,
            'date' => $this->game->formattedStart(),
            'time' => $this->game->ends_at->copy()->setTimezone($this->game->timezone)->locale(app()->getLocale())->isoFormat('LT'),
            'hours' => Game::AUTOMATIC_END_HOURS_AFTER,
        ];

        return (new MailMessage)
            ->subject(__('games.mail.overtime.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.overtime.line', $replacements))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
