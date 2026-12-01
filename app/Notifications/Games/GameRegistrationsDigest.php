<?php

namespace App\Notifications\Games;

use App\Models\Game;
use App\Notifications\Concerns\AboutGame;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Email to the organizer of a game naming the players who registered since the previous one (see
 * `SendGameRegistrationDigests`), with the seats now taken. Only sent to an organizer who wants these emails: the app
 * already told them about each registration.
 *
 * Dropped when the game was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class GameRegistrationsDigest extends Notification implements ShouldQueue
{
    use AboutGame, Queueable;

    /**
     * @param  list<string>  $playerNames
     */
    public function __construct(public Game $game, public array $playerNames) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->playerNames);
        $replacements = [
            'name' => $this->game->resource()->name,
            'date' => $this->game->formattedStart(),
            'players' => implode(', ', $this->playerNames),
            'taken' => $this->game->seatsTaken(),
            'capacity' => $this->game->capacity,
        ];

        return (new MailMessage)
            ->subject(trans_choice('games.mail.digest.subject', $count, $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]))
            ->line(trans_choice('games.mail.digest.line', $count, $replacements))
            ->line(__('games.mail.digest.seats', $replacements))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
