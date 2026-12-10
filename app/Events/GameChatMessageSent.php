<?php

namespace App\Events;

use App\Models\GamePlay;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A message of the chat of a room (see `GamePlay::say()`), sent to the room.
 */
class GameChatMessageSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array{id: string, user_id: string, text: string, sent_at: string}  $message
     */
    public function __construct(public GamePlay $gamePlay, public array $message) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel("games.{$this->gamePlay->game_id}.play");
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    /**
     * @return array{id: string, user_id: string, text: string, sent_at: string}
     */
    public function broadcastWith(): array
    {
        return $this->message;
    }
}
