<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExportWordGroupsRequest;
use App\Http\Resources\WordGroupResource;
use App\Models\GroupCollection;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Every word of a group, of several groups or of a collection, unpaginated, with its score (upvotes minus downvotes),
 * for the Skribbl.io export of a prepared game. The SPA leaves out the words scored too low, deduplicates, shuffles and
 * formats the list, combining the groups.
 */
class WordExportController extends Controller
{
    public function wordGroup(WordGroup $wordGroup): JsonResponse
    {
        Gate::authorize('view', $wordGroup);

        $words = $wordGroup->words()->forExport()->get();

        return response()->json(['data' => self::exportedWords($words)]);
    }

    /**
     * The requested groups that the current user can see (`ids[]`, at most `Game::MAX_WORD_GROUPS`), sorted by name, each
     * described like everywhere else (`WordGroupResource`, for the cards of a prepared game) with its words sorted by
     * name, `words_count` counting them; those that do not exist or are hidden are left out, without telling which.
     */
    public function wordGroups(ExportWordGroupsRequest $request): JsonResponse
    {
        $wordGroups = WordGroup::query()
            ->whereKey($request->wordGroupIds())
            ->visibleTo($request->user())
            ->with(['creator', 'words' => fn (HasMany $query) => $query->forExport()])
            ->withIsFavorite($request->user())
            ->orderBy('name')
            ->get();

        return response()->json(['data' => [
            'word_groups' => $wordGroups->map(fn (WordGroup $wordGroup): array => [
                ...(new WordGroupResource($wordGroup))->resolve($request),
                'words_count' => $wordGroup->words->count(),
                'words' => self::exportedWords($wordGroup->words),
            ]),
        ]]);
    }

    /**
     * The groups of the collection that the current user can see, sorted by name, each with its words
     * sorted by name (nothing tells that other groups are hidden from them). The SPA lets the user
     * pick which groups to export, and adds them to the export composer.
     */
    public function groupCollection(Request $request, GroupCollection $groupCollection): JsonResponse
    {
        Gate::authorize('view', $groupCollection);

        $wordGroups = $groupCollection->wordGroups()
            ->visibleTo($request->user())
            ->with(['words' => fn (HasMany $query) => $query->forExport()])
            ->orderBy('name')
            ->get(['word_groups.id', 'word_groups.name']);

        return response()->json(['data' => [
            'word_groups' => $wordGroups->map(fn (WordGroup $wordGroup): array => self::exportedWordGroup($wordGroup)),
        ]]);
    }

    /**
     * @return array{id: string, name: string, words: list<array{name: string, score: int}>}
     */
    private static function exportedWordGroup(WordGroup $wordGroup): array
    {
        return [
            'id' => $wordGroup->id,
            'name' => $wordGroup->name,
            'words' => self::exportedWords($wordGroup->words),
        ];
    }

    /**
     * @param  EloquentCollection<int, Word>  $words  loaded by `WordBuilder::forExport()`
     * @return list<array{name: string, score: int}>
     */
    private static function exportedWords(EloquentCollection $words): array
    {
        return $words->map(fn (Word $word): array => ['name' => $word->name, 'score' => (int) $word->score])->values()->all();
    }
}
