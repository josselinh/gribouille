<?php

namespace App\Http\Controllers\Api;

use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A user's page, as seen by the current user: their name, registration date, and counts for the items and games
 * visible to the current user (including their own private items when viewing their own page). The counts keep the
 * items in a language (`language`, that of the version of the site), every language without it. The email address is
 * never exposed.
 */
class UserProfileController extends Controller
{
    public function show(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        $language = $this->language($request);

        $wordGroupsCount = WordGroup::visibleTo($viewer)
            ->createdBy($user)
            ->inLanguage($language)
            ->count();

        $groupCollectionsCount = GroupCollection::visibleTo($viewer)
            ->createdBy($user)
            ->inLanguage($language)
            ->count();

        $wordsCount = Word::query()
            ->where('created_by', $user->getKey())
            ->whereHas('wordGroup', fn ($query) => $query
                ->visibleTo($viewer)
                ->inLanguage($language))
            ->count();

        $upcomingGamesCount = Game::query()
            ->organizedBy($user)
            ->visibleTo($viewer)
            ->notCancelled()
            ->withStatuses([GameStatus::Upcoming, GameStatus::Ongoing])
            ->inLanguage($language)
            ->count();

        $organizedGamesCount = Game::query()
            ->organizedBy($user)
            ->visibleTo($viewer)
            ->notCancelled()
            ->inLanguage($language)
            ->count();

        $playedGamesCount = Game::query()
            ->visibleTo($viewer)
            ->withStatus(GameStatus::Past)
            ->inLanguage($language)
            ->playedById($user->getKey())
            ->count();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $request->user() !== null ? $user->avatar_url : null,
                'created_at' => $user->created_at?->toISOString(),
                'stats' => [
                    'word_groups_count' => $wordGroupsCount,
                    'group_collections_count' => $groupCollectionsCount,
                    'words_count' => $wordsCount,
                    'upcoming_games_count' => $upcomingGamesCount,
                    'organized_games_count' => $organizedGamesCount,
                    'played_games_count' => $playedGamesCount,
                ],
            ],
        ]);
    }

    /**
     * The language of the items counted, if one is asked.
     */
    private function language(Request $request): ?Locale
    {
        $request->validate(['language' => ['nullable', Rule::enum(Locale::class)]]);

        return $request->enum('language', Locale::class);
    }
}
