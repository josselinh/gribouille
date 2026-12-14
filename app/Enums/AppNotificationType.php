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

    /** To the players of a game played on Gribouille: its room opened. */
    case GameRoomOpened = 'game_room_opened';

    /** To the players of a game: its organizer cancelled it, possibly to reschedule it. */
    case GameCancelled = 'game_cancelled';

    /** To the players of a game: it was deleted, by its organizer or with their account. */
    case GameDeleted = 'game_deleted';

    /** To a player: the game starts tomorrow or within the hour, as they asked to be reminded. */
    case GameReminder = 'game_reminder';

    /** To an organizer: their game went past its estimated end, and they end it once over. */
    case GameOvertime = 'game_overtime';

    /** To an organizer: their game played elsewhere starts soon and its link is not published. */
    case GameLinkMissing = 'game_link_missing';

    /** To an organizer: a player took the last seat of their game. */
    case GameFull = 'game_full';

    /** To the players of a game played on Gribouille: its play is over, its ranking and gallery are on its page. */
    case GameResults = 'game_results';

    /** To a user with a matching game alert: a new upcoming game was planned, rescheduled or made public. */
    case GameAlertMatched = 'game_alert_matched';
}
