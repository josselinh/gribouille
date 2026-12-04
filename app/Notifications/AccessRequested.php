<?php

namespace App\Notifications;

use App\Enums\AppNotificationType;
use App\Enums\EmailNotification;
use App\Http\Pages\IndexedLocales;
use App\Models\GroupCollectionAccessRequest;
use App\Models\WordGroupAccessRequest;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the creator of a group or collection that someone asked to access it (when private) or to
 * contribute to it (when public and open to its members only).
 *
 * Dropped when the request or the user was deleted (e.g. an account deleted) before it was sent.
 */
#[DeleteWhenMissingModels]
class AccessRequested extends Notification implements ShouldQueue
{
    use Queueable, ShownInApp;

    public function __construct(public WordGroupAccessRequest|GroupCollectionAccessRequest $accessRequest) {}

    /**
     * Get the notification's delivery channels: the app's notifications, and an email unless the creator turned
     * these emails off.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $kind = $this->accessRequest instanceof WordGroupAccessRequest
            ? EmailNotification::WordGroupAccessRequested
            : EmailNotification::GroupCollectionAccessRequested;

        return $this->channels($notifiable->wantsEmail($kind));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::AccessRequested;
    }

    /**
     * Not shown in the app when the request was already decided by the time the notification is sent (it is
     * queued): it would only say what the creator already did.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel !== 'database' || $this->accessRequest->fresh()?->isPending() === true;
    }

    /**
     * @return array{kind: string, item_id: string, actor_id: string, access_request_id: string, purpose: string}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => self::itemKind($this->accessRequest->item),
            'item_id' => $this->accessRequest->item->getKey(),
            'actor_id' => $this->accessRequest->requester->getKey(),
            'access_request_id' => $this->accessRequest->getKey(),
            'purpose' => $this->accessRequest->isForContribution() ? 'contribution' : 'access',
        ];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $request = __(
            $this->accessRequest->isForContribution() ? 'access_requests.mail.requested.contribution' : 'access_requests.mail.requested.access',
            ['requester' => $this->accessRequest->requester->name, 'target' => $this->accessRequest->accessTarget()],
        );

        return (new MailMessage)
            ->subject($request)
            ->greeting(__('access_requests.mail.greeting', ['name' => $notifiable->name]))
            ->line("{$request}.")
            ->action(__('access_requests.mail.requested.action'), IndexedLocales::urlIn($this->accessRequest->itemPath(), $this->accessRequest->item->language))
            ->line(__('access_requests.mail.requested.outro'));
    }
}
