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
 * Tells the first registered player of a game that its previous organizer left and transferred organization to them.
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameOrganizerTransferred extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game, public User $previousOrganizer) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameChanges));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameOrganizerTransferred;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            ...self::gameData($this->game),
            'actor_id' => $this->previousOrganizer->getKey(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = [
            'name' => $this->game->title,
            'date' => $this->game->formattedStart(),
            'previous' => $this->previousOrganizer->name,
        ];

        return (new MailMessage)
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->subject(__('games.mail.organizer_transferred.subject', $replacements))
            ->line(__('games.mail.organizer_transferred.line', $replacements))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
