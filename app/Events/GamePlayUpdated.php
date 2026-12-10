<?php

namespace App\Events;

use App\Http\Resources\GamePlayResource;
use App\Models\GamePlay;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The play of a room changed: its state, as anyone in the room may know it (never the word of a turn being played), is
 * sent to the room once the change is saved. Each player then asks for what only they may know (see
 * `GamePlayResource`), when they need it.
 */
class GamePlayUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public GamePlay $gamePlay) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel("games.{$this->gamePlay->game_id}.play");
    }

    public function broadcastAs(): string
    {
        return 'play.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return GamePlayResource::forRoom($this->gamePlay->fresh());
    }
}
