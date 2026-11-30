<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WordGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The current user's favorite word groups.
 */
class FavoriteWordGroupController extends Controller
{
    /**
     * Add a group to the favorites. Adding it again does nothing.
     */
    public function update(Request $request, WordGroup $wordGroup): Response
    {
        Gate::authorize('favorite', $wordGroup);

        $wordGroup->addToFavoritesOf($request->user());

        return response()->noContent();
    }

    /**
     * Remove a group from the favorites, even if it is no longer visible. Removing it again does nothing.
     */
    public function destroy(Request $request, WordGroup $wordGroup): Response
    {
        $request->user()->favoriteWordGroups()->detach($wordGroup);

        return response()->noContent();
    }
}
