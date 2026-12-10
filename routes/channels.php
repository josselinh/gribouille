<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Channels of the real-time features, authorized by `POST /api/broadcasting/auth` (Sanctum session, verified users
 * only, see `bootstrap/app.php`).
 */

/*
 * The room of a game played on Gribouille: a presence channel of its players, who see who is connected. Its members
 * also whisper to each other (the strokes of the drawer), Reverb adding the authenticated `user_id` to each whisper.
 */
Broadcast::channel('games.{game}.play', function (User $user, Game $game): array|false {
    if ($user->cannot('play', $game)) {
        return false;
    }

    return ['id' => $user->getKey(), 'name' => $user->name];
});

/*
 * The notifications of the app of a user: their devices are told when one is stored (`AppNotificationStored`).
 */
Broadcast::channel('users.{userId}.notifications', fn (User $user, string $userId): bool => $user->getKey() === $userId);
