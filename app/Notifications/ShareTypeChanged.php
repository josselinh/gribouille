<?php

namespace App\Notifications;

use App\Enums\AppNotificationType;
use App\Enums\EmailNotification;
use App\Enums\ShareType;
use App\Http\Pages\IndexedLocales;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use App\Notifications\Concerns\ShownInApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells a member that the creator changed their type of sharing (view, partial or full) of a group or collection.
 *
 * Dropped when the item or the member was deleted before it was sent.
 */
#[DeleteWhenMissingModels]
class ShareTypeChanged extends Notification implements ShouldQueue
{
    use Queueable, ShownInApp;

    public function __construct(public WordGroup|GroupCollection $item, public ShareType $shareType) {}

    /**
     * Get the notification's delivery channels: the app's notifications, and an email unless the member turned
     * these emails off.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable->wantsEmail(EmailNotification::ShareTypeChanged));
    }

    public function appNotificationType(): AppNotificationType
    {
        return AppNotificationType::ShareTypeChanged;
    }

    /**
     * @return array{kind: string, item_id: string, actor_id: string, share_type: string}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => self::itemKind($this->item),
            'item_id' => $this->item->getKey(),
            'actor_id' => $this->item->created_by,
            'share_type' => $this->shareType->value,
        ];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        [$kind, $path] = $this->item instanceof WordGroup
            ? ['word_group', "/groups/{$this->item->getKey()}"]
            : ['group_collection', "/collections/{$this->item->getKey()}"];
        $replacements = ['creator' => $this->item->creator->name, 'name' => $this->item->name];

        return (new MailMessage)
            ->subject(__("access_requests.mail.share_type_changed.subject.{$kind}", $replacements))
            ->greeting(__('access_requests.mail.greeting', ['name' => $notifiable->name]))
            ->line(__("access_requests.mail.share_type_changed.line.{$kind}", $replacements))
            ->line(__("access_requests.mail.share_type.{$this->shareType->value}.{$kind}"))
            ->action(__('access_requests.mail.open'), IndexedLocales::urlIn($path, $this->item->language));
    }
}
