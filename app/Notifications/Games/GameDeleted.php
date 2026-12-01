<?php

namespace App\Notifications\Games;

use App\Enums\AppNotificationType;
use App\Enums\EmailNotification;
use App\Models\Game;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the players of a game still to be played that it was deleted: by its organizer, or with its group, its
 * collection or its organizer's account. The game no longer exists when it is sent, so the notification keeps what it
 * says (the name of the item, the date): it is shown in the app without leading anywhere.
 */
class GameDeleted extends Notification implements ShouldQueue
{
    use Queueable, ShownInApp;

    public function __construct(
        public string $itemName,
        public string $scheduledAt,
        public string $timezone,
        public ?string $organizerId,
    ) {}

    /**
     * What the notification keeps of a game about to be deleted.
     */
    public static function of(Game $game): self
    {
        return new self($game->resource()->name, $game->scheduled_at->toIso8601String(), $game->timezone, $game->organizer_id);
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameCancelled));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameDeleted;
    }

    /**
     * No `item_id`: the game no longer exists; its name is kept instead (`item_name`).
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'games',
            'item_id' => null,
            'item_name' => $this->itemName,
            'scheduled_at' => $this->scheduledAt,
            'timezone' => $this->timezone,
            'actor_id' => $this->organizerId,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replacements = ['name' => $this->itemName, 'date' => Game::formatStart(now()->parse($this->scheduledAt), $this->timezone)];

        return (new MailMessage)
            ->subject(__('games.mail.deleted.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.deleted.line', $replacements))
            ->line(__('games.mail.outro'));
    }
}
