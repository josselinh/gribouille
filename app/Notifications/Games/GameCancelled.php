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
 * Tells the players of a game that its organizer cancelled it, or rescheduled it (`rescheduled_to_id`): they are not
 * registered for the new game, which the notification leads to.
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameCancelled extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameCancelled));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameCancelled;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            ...self::gameData($this->game),
            'actor_id' => $this->game->organizer_id,
            'rescheduled_to_id' => $this->game->rescheduled_to_id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = ['name' => $this->game->resource()->name, 'date' => $this->game->formattedStart()];
        $newGame = $this->game->rescheduledTo;

        $mail = (new MailMessage)->greeting(__('games.mail.greeting', ['name' => $notifiable->name]));
        if ($newGame === null) {
            return $mail
                ->subject(__('games.mail.cancelled.subject', $replacements))
                ->line(__('games.mail.cancelled.line', $replacements))
                ->line(__('games.mail.outro'));
        }

        return $mail
            ->subject(__('games.mail.rescheduled.subject', $replacements))
            ->line(__('games.mail.rescheduled.line', [...$replacements, 'new_date' => $newGame->formattedStart()]))
            ->action(__('games.mail.rescheduled.action'), self::gameUrl($newGame))
            ->line(__('games.mail.outro'));
    }
}
