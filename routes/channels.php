<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Channels of the real-time features, authorized by `POST /api/broadcasting/auth` (Sanctum session, verified users
 * only, see `bootstrap/app.php`).
 */

/*
 * The room of a game played on Gribouille: a presence channel of its players and of its spectators, who receive its
 * state. Its members also whisper to each other (the strokes of the drawer), Reverb adding the authenticated `user_id`
 * to each whisper; only those of the drawer of the turn are drawn.
 */
Broadcast::channel('games.{game}.play', function (User $user, Game $game): array|false {
    if ($user->cannot('play', $game) && $user->cannot('watch', $game)) {
        return false;
    }

    return ['id' => $user->getKey(), 'name' => $user->name];
});

/*
 * The comments of the spectators of a room while its play goes on, which its players never receive.
 */
Broadcast::channel('games.{game}.spectators', fn (User $user, Game $game): bool => $user->can('watch', $game));

/*
 * Private team/role chat channels for Intercept rounds: clue-givers, defenders, and guessers each stay isolated.
 */
Broadcast::channel('games.{game}.intercept.{scope}', function (User $user, Game $game, string $scope): bool {
    if ($user->cannot('play', $game)) {
        return false;
    }

    $round = $game->play?->currentInterceptRound();

    return $round !== null && $round->chatScopeFor($user->getKey())?->value === $scope;
});

/*
 * The notifications of the app of a user: their devices are told when one is stored (`AppNotificationStored`).
 */
Broadcast::channel('users.{userId}.notifications', fn (User $user, string $userId): bool => $user->getKey() === $userId);
