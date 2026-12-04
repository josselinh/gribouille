<?php

namespace App\Notifications\Concerns;

use App\Http\Pages\IndexedLocales;
use App\Models\Game;

/**
 * A notification about a game, used with ShownInApp: its `data` names the game by id (`kind` "games"), the date it
 * starts and the time zone it is presented in, so that the app writes "the game of Friday 15 at 19:30 on Animals" with
 * the current name of its group or collection.
 */
trait AboutGame
{
    /**
     * @return array{kind: string, item_id: string, scheduled_at: string, timezone: string}
     */
    protected static function gameData(Game $game): array
    {
        return [
            'kind' => 'games',
            'item_id' => $game->getKey(),
            'scheduled_at' => $game->scheduled_at->toIso8601String(),
            'timezone' => $game->timezone,
        ];
    }

    /**
     * The address of the page of the game, in the version of the site of its language.
     */
    protected static function gameUrl(Game $game): string
    {
        return IndexedLocales::urlIn("/games/{$game->getKey()}", $game->language);
    }
}
