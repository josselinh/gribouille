<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells a user's open devices on their private channel that their account was just suspended.
 */
class UserSuspended implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public string $userId,
        public string $message,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(AppNotificationStored::channelName($this->userId));
    }

    public function broadcastAs(): string
    {
        return 'user.suspended';
    }

    /**
     * @return array{message: string}
     */
    public function broadcastWith(): array
    {
        return [
            'message' => $this->message,
        ];
    }
}
