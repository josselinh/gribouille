<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWordGroupRequest;
use App\Http\Requests\UpdateWordGroupRequest;
use App\Http\Resources\WordGroupResource;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WordGroupController extends Controller
{
    /**
     * Create a group owned by the current user, in their content language unless another one is given.
     */
    public function store(StoreWordGroupRequest $request): JsonResponse
    {
        $wordGroup = $request->user()->wordGroups()->create([
            'language' => $request->user()->content_locale,
            ...$request->validated(),
        ]);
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
