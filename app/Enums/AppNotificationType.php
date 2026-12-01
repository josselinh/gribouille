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

    /** To an organizer: someone registered for their game. */
    case GameRegistered = 'game_registered';

    /** To the players of a game: its organizer published the link of the room. */
    case GameLinkPublished = 'game_link_published';

    /** To the players of a game: its organizer cancelled it, possibly to reschedule it. */
    case GameCancelled = 'game_cancelled';

    /** To the players of a game: it is suspended, its organizer no longer seeing its group or collection. */
    case GameSuspended = 'game_suspended';

    /** To the players of a game: it was deleted, by its organizer or with its group, collection or organizer. */
    case GameDeleted = 'game_deleted';

    /** To an organizer: someone added their game to their favorites. */
    case GameFavorited = 'game_favorited';

    /** To a player: the game starts tomorrow or within the hour, as they asked to be reminded. */
    case GameReminder = 'game_reminder';
}
