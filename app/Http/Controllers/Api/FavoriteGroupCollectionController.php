<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GroupCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The current user's favorite collections.
 */
class FavoriteGroupCollectionController extends Controller
{
    /**
     * Add a collection to the favorites. Adding it again does nothing.
     */
    public function update(Request $request, GroupCollection $groupCollection): Response
    {
        Gate::authorize('favorite', $groupCollection);

        $groupCollection->addToFavoritesOf($request->user());

        return response()->noContent();
    }

    /**
     * Remove a collection from the favorites, even if it is no longer visible. Removing it again does nothing.
     */
    public function destroy(Request $request, GroupCollection $groupCollection): Response
    {
        $request->user()->favoriteGroupCollections()->detach($groupCollection);

        return response()->noContent();
    }
}
