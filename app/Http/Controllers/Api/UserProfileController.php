<?php

namespace App\Http\Controllers\Api;

use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Resources\GroupCollectionResource;
use App\Http\Resources\WordGroupResource;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Another user's page, as seen by the current user: their name, and the groups and collections they
 * created that the current user can see (public ones and private ones shared with the current user).
 * On their own page, users see it as the others do: only their public items. The lists keep the items in a language
 * (`language`, that of the version of the site), every language without it. The email address is never exposed.
 */
class UserProfileController extends Controller
{
    /**
     * Number of items per page in listings.
     */
    private const int PER_PAGE = 12;

    public function show(Request $request, User $user): JsonResponse
    {
        $viewer = $this->viewer($request, $user);
        $language = $this->language($request);

        $wordGroupsCount = WordGroup::visibleTo($viewer)
            ->createdBy($user)
            ->inLanguage($language)
            ->count();

        $groupCollectionsCount = GroupCollection::visibleTo($viewer)
            ->createdBy($user)
            ->inLanguage($language)
            ->count();

        $organizedGamesCount = Game::query()
            ->organizedBy($user)
            ->visibleTo(null)
            ->notCancelled()
            ->when($language !== null, fn ($query) => $query->where('language', $language))
            ->count();

        $playedGamesCount = Game::query()
            ->visibleTo(null)
            ->withStatus(GameStatus::Past)
            ->when($language !== null, fn ($query) => $query->where('language', $language))
            ->whereHas('play.participants', fn ($query) => $query
                ->where('users.id', $user->getKey())
                ->whereNull('game_play_participants.excluded_at'))
            ->count();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $request->user() !== null ? $user->avatar_url : null,
                'stats' => [
                    'word_groups_count' => $wordGroupsCount,
                    'group_collections_count' => $groupCollectionsCount,
                    'organized_games_count' => $organizedGamesCount,
                    'played_games_count' => $playedGamesCount,
                ],
            ],
        ]);
    }

    public function wordGroups(Request $request, User $user): AnonymousResourceCollection
    {
        $wordGroups = WordGroup::visibleTo($this->viewer($request, $user))
            ->createdBy($user)
            ->inLanguage($this->language($request))
            ->withCount('words')
            ->withIsFavorite($request->user())
            ->latestUpdatedFirst()
            ->paginate(self::PER_PAGE);

        return WordGroupResource::collection($wordGroups);
    }

    public function groupCollections(Request $request, User $user): AnonymousResourceCollection
    {
        $viewer = $this->viewer($request, $user);
        $groupCollections = GroupCollection::visibleTo($viewer)
            ->createdBy($user)
            ->inLanguage($this->language($request))
            ->withVisibleWordGroupsCount($viewer)
            ->withIsFavorite($request->user())
            ->latestUpdatedFirst()
            ->paginate(self::PER_PAGE);

        return GroupCollectionResource::collection($groupCollections);
    }

    /**
     * The language of the items listed, if one is asked.
     */
    private function language(Request $request): ?Locale
    {
        $request->validate(['language' => ['nullable', Rule::enum(Locale::class)]]);

        return $request->enum('language', Locale::class);
    }

    /**
     * Whose eyes the page is seen through: the current user, or, on their own page, nobody in particular,
     * so that only the public items are listed, as for every other user.
     */
    private function viewer(Request $request, User $user): ?User
    {
        return $user->is($request->user()) ? null : $request->user();
    }
}
