<?php

namespace App\Events;

use App\Enums\GameInterceptChatScope;
use App\Models\GamePlay;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A private team/role chat message during an Intercept round.
 */
class GameInterceptMessageSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array{id: string, scope: string, user_id: ?string, user_name: string, text: string, sent_at: string}  $message
     */
    public function __construct(
        public GamePlay $gamePlay,
        public GameInterceptChatScope $scope,
        public array $message,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("games.{$this->gamePlay->game_id}.intercept.{$this->scope->value}");
    }

    public function broadcastAs(): string
    {
        return 'intercept.message';
    }

    /**
     * @return array{id: string, scope: string, user_id: ?string, user_name: string, text: string, sent_at: string}
     */
    public function broadcastWith(): array
    {
        return $this->message;
    }
}
