<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Keeps only the latest notifications of each user in the app, once a new one is stored.
 */
class PruneAppNotifications
{
    /**
     * Number of notifications kept per user.
     */
    public const int KEPT = 50;

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return;
        }

        $keptIds = $event->notifiable->notifications()->limit(self::KEPT)->pluck('id');

        $event->notifiable->notifications()->whereKeyNot($keptIds)->delete();
    }
}
