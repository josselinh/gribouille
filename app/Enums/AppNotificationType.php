<?php

namespace App\Enums;

/**
 * Kind of a notification shown in the app (the `type` column of `notifications`), whatever its emails.
 */
enum AppNotificationType: string
{
    /** To a creator: someone asked to access, or to contribute to, their group or collection. */
    case AccessRequested = 'access_requested';

    /** To a requester: the creator accepted or refused their request. */
    case AccessRequestDecided = 'access_request_decided';

    /** To a member: the creator changed their type of sharing. */
    case ShareTypeChanged = 'share_type_changed';

    /** To a creator: someone added their group or collection to their favorites. */
    case ItemFavorited = 'item_favorited';
}
