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
 * Email to the organizer of a game naming the players who registered and those who left since the previous one (see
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
     * @param  list<string>  $leftNames
     */
    public function __construct(public Game $game, public array $playerNames, public array $leftNames = []) {}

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
            'name' => $this->game->title,
            'date' => $this->game->formattedStart(),
            'players' => implode(', ', $this->playerNames),
            'left' => implode(', ', $this->leftNames),
            'taken' => $this->game->seatsTaken(),
            'capacity' => $this->game->capacity,
        ];

        $message = (new MailMessage)
            ->subject($this->leftNames === []
                ? trans_choice('games.mail.digest.subject', $count, $replacements)
                : __('games.mail.digest.subject_changes', $replacements))
            ->greeting(__('games.mail.greeting', ['name' => $notifiable->name]));
        if ($count > 0) {
            $message->line(trans_choice('games.mail.digest.line', $count, $replacements));
        }
        if ($this->leftNames !== []) {
            $message->line(trans_choice('games.mail.digest.left', count($this->leftNames), $replacements));
        }

        return $message
            ->line(__('games.mail.digest.seats', $replacements))
            ->action(__('games.mail.open'), self::gameUrl($this->game))
            ->line(__('games.mail.outro'));
    }
}
