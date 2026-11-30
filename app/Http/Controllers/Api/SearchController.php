<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Http\Resources\GroupCollectionResource;
use App\Http\Resources\WordGroupResource;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Searches, by name, the groups and collections the current user can see (their own and public ones), in one
 * language or in all of them, among everything, the user's own items, other users', their favorites or the items
 * shared with them.
 * Names starting with the search come first, then the chosen sort (the scope's default: most recently updated,
 * favorited or shared).
 */
class SearchController extends Controller
{
    public function wordGroups(SearchRequest $request): AnonymousResourceCollection
    {
        $wordGroups = WordGroup::visibleTo($request->user())
            ->inSearchScope($request->scope(), $request->user())
            ->inLanguage($request->language())
            ->nameContains($request->search())
            ->with('creator')
            ->withCount('words')
            ->withIsFavorite($request->user())
            ->orderByNameRelevance($request->search())
            ->orderBySearchSort($request->sort(), $request->direction(), 'words_count', $request->user())
            ->paginate($request->perPage())
            ->withQueryString();

        return WordGroupResource::collection($wordGroups);
    }

    public function groupCollections(SearchRequest $request): AnonymousResourceCollection
    {
        $groupCollections = GroupCollection::visibleTo($request->user())
            ->inSearchScope($request->scope(), $request->user())
            ->inLanguage($request->language())
            ->nameContains($request->search())
            ->with('creator')
            ->withCount('wordGroups')
            ->withIsFavorite($request->user())
            ->orderByNameRelevance($request->search())
            ->orderBySearchSort($request->sort(), $request->direction(), 'word_groups_count', $request->user())
            ->paginate($request->perPage())
            ->withQueryString();

        return GroupCollectionResource::collection($groupCollections);
    }
}
