<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWordGroupRequest;
use App\Http\Requests\UpdateWordGroupRequest;
use App\Http\Resources\WordGroupResource;
use App\Models\Game;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WordGroupController extends Controller
{
    /**
     * Loads the requested word groups the current user can see, with their word counts.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.Game::MAX_WORD_GROUPS],
            'ids.*' => ['uuid'],
        ]);

        $wordGroups = WordGroup::query()
            ->whereKey(array_values(array_unique($validated['ids'])))
            ->visibleTo($request->user())
            ->with('creator')
            ->withCount('words')
            ->withIsFavorite($request->user())
            ->orderBy('name')
            ->get();

        return WordGroupResource::collection($wordGroups);
    }

    /**
     * Create a group owned by the current user, in the language given (that of the version of the site).
     */
    public function store(StoreWordGroupRequest $request): JsonResponse
    {
        $wordGroup = $request->user()->wordGroups()->create($request->validated());
        $wordGroup->setAttribute('is_favorite', false);

        return (new WordGroupResource($wordGroup))->response()->setStatusCode(201);
    }

    public function show(Request $request, WordGroup $wordGroup): WordGroupResource
    {
        Gate::authorize('view', $wordGroup);

        return new WordGroupResource($wordGroup->load('creator')->loadIsFavorite($request->user()));
    }

    /**
     * Update a group; its language, chosen on creation, cannot change.
     */
    public function update(UpdateWordGroupRequest $request, WordGroup $wordGroup): WordGroupResource
    {
        $wordGroup->update($request->validated());

        return new WordGroupResource($wordGroup->load('creator')->loadIsFavorite($request->user()));
    }

    /**
     * Delete a group with its words; it is removed from the collections containing it, which may leave a collection empty.
     * Users who cannot see the item get a 404, the others a 403.
     */
    public function destroy(WordGroup $wordGroup): Response
    {
        Gate::authorize('view', $wordGroup);
        Gate::authorize('delete', $wordGroup);

        $wordGroup->delete();

        return response()->noContent();
    }
}
