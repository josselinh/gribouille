<?php

namespace App\Notifications\Concerns;

use App\Enums\AppNotificationType;
use App\Models\GroupCollection;
use App\Models\WordGroup;

/**
 * A notification always stored for the app's notifications (`database` channel), and also emailed when the
 * recipient turned that email on. Its `data` names the item by kind and id, and the user who acted by id:
 * their current names are read when the notifications are listed.
 */
trait ShownInApp
{
    abstract public function appNotificationType(): AppNotificationType;

    /**
     * @return list<string>
     */
    protected function channels(bool $wantsEmail): array
    {
        return $wantsEmail ? ['database', 'mail'] : ['database'];
    }

    /**
     * Stored in the `type` column, instead of the class name.
     */
    public function databaseType(object $notifiable): string
    {
        return $this->appNotificationType()->value;
    }

    /**
     * @return 'word-groups'|'group-collections'
     */
    protected static function itemKind(WordGroup|GroupCollection $item): string
    {
        return $item instanceof WordGroup ? 'word-groups' : 'group-collections';
    }
}
