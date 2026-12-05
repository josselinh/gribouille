<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListCollectionTargetsRequest;
use App\Http\Resources\GroupCollectionResource;
use App\Models\Builders\GroupCollectionBuilder;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The collections a group can be added to by the current user, for the dialog of the "Add to a collection" button of
 * a group page: those they can add groups to, in the group's language, each flagged with `contains_word_group`.
 */
class WordGroupCollectionTargetController extends Controller
{
    /**
     * With `group_collection_id`, only that collection when it is still a target (the one the SPA remembers). Otherwise
     * a page of them, searched, filtered and sorted like the Explorer's collections.
     */
    public function __invoke(ListCollectionTargetsRequest $request, WordGroup $wordGroup): AnonymousResourceCollection
    {
        $user = $request->user();
        $targets = GroupCollection::query()->targetsFor($user, $wordGroup);

        if ($request->filled('group_collection_id')) {
            return GroupCollectionResource::collection(
                $targets->whereKey($request->validated('group_collection_id'))->get(),
            );
        }

        return GroupCollectionResource::collection($targets
            ->inSearchScope($request->ownerScope(), $user)
            ->when($request->onlyFavorites(), fn (GroupCollectionBuilder $query) => $query->whereFavoritedBy($user))
            ->nameContains($request->search())
            ->orderByNameRelevance($request->search())
            ->orderBySearchSort($request->sort(), $request->direction(), 'word_groups_count', $user)
            ->paginate($request->perPage())
            ->withQueryString());
    }
}
