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
 * Tells the players of a game played on Gribouille, its organizer included, that its room opened by itself shortly
 * before the start (`GamePlay::OPENS_MINUTES_BEFORE`), with a link to enter it: the email of a link published elsewhere (EmailNotification::GameJoining).
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameRoomOpened extends Notification implements ShouldQueue
{
    use AboutGame, Queueable, ShownInApp;

    public function __construct(public Game $game) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::GameJoining));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::GameRoomOpened;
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
            ->subject(__('games.mail.room_opened.subject', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('games.mail.room_opened.line', $replacements))
            ->action(__('games.mail.room_opened.action'), IndexedLocales::urlIn("/games/{$this->game->getKey()}/play", $this->game->language))
            ->line(__('games.mail.outro'));
    }
}
