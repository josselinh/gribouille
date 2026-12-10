<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A notification of the app was stored for a user: their devices are told on their private channel, without its
 * content, and ask for the number of unread ones again (the bell's badge). Queued, so that an unreachable Reverb never
 * fails the notification.
 */
class AppNotificationStored implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public string $userId) {}

    public static function channelName(User|string $user): string
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        return "users.{$userId}.notifications";
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(self::channelName($this->userId));
    }

    public function broadcastAs(): string
    {
        return 'notification.stored';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
