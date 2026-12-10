<?php

namespace App\Listeners;

use App\Events\AppNotificationStored;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Tells the devices of a user that a notification of the app was stored for them (see `AppNotificationStored`), once
 * it is in the database, so that the number of unread ones they ask for counts it.
 */
class AnnounceAppNotification
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return;
        }

        AppNotificationStored::dispatch($event->notifiable->getKey());
    }
}
