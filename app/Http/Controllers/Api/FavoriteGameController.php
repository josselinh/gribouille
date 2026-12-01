<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The current user's favorite games, which they follow (waiting to see who registers, for example).
 */
class FavoriteGameController extends Controller
{
    /**
     * Add a game to the favorites, telling its organizer. Adding it again does nothing.
     */
    public function update(Request $request, Game $game): Response
    {
        Gate::authorize('favorite', $game);

        $game->addToFavoritesOf($request->user());

        return response()->noContent();
    }

    /**
     * Remove a game from the favorites, even if it is no longer visible. Removing it again does nothing.
     */
    public function destroy(Request $request, Game $game): Response
    {
        $request->user()->favoriteGames()->detach($game);

        return response()->noContent();
    }
}
