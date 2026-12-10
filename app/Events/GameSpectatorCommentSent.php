<?php

namespace App\Events;

use App\Models\GamePlay;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A comment of a spectator while the play of a room goes on (see `GamePlay::comment()`), sent to its spectators only:
 * its players never receive it.
 */
class GameSpectatorCommentSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array{id: string, user_id: string, user_name: string, is_spectator: bool, text: string, sent_at: string}  $message
     */
    public function __construct(public GamePlay $gamePlay, public array $message) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("games.{$this->gamePlay->game_id}.spectators");
    }

    public function broadcastAs(): string
    {
        return 'spectator.comment';
    }

    /**
     * @return array{id: string, user_id: string, user_name: string, is_spectator: bool, text: string, sent_at: string}
     */
    public function broadcastWith(): array
    {
        return $this->message;
    }
}
