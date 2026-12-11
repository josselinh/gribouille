<?php

namespace App\Notifications\Games;

use App\Enums\AppNotificationType;
use App\Enums\EmailNotification;
use App\Http\Pages\IndexedLocales;
use App\Models\Game;
use App\Notifications\Concerns\AboutGame;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the organizer of a game played elsewhere than on Gribouille that its players should now see its link, which
 * is not published, with a link to the page managing the game: the email of a link published
 * (EmailNotification::GameOrganizing).
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameLinkMissing extends Notification implements ShouldQueue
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
        return AppNotificationType::GameLinkMissing;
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
        $replacements = ['name' => $this->game->title, 'date' => $this->game->formattedStart()];

        return (new MailMessage)
            ->subject(__('games.mail.link_missing.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.link_missing.line', $replacements))
            ->action(__('games.mail.link_missing.action'), IndexedLocales::urlIn("/games/{$this->game->getKey()}/edit", $this->game->language))
            ->line(__('games.mail.outro'));
    }
}
