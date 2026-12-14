<?php

namespace App\Http\Controllers\Api;

use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGameAlertRequest;
use App\Http\Requests\UpdateGameAlertRequest;
use App\Http\Resources\GameAlertResource;
use App\Models\GameAlert;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Saved search alerts for upcoming games, owned by the authenticated user.
 */
class GameAlertController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $alerts = $user->gameAlerts()->latest()->get();

        $this->attachWordGroupNames($alerts, $user);

        return GameAlertResource::collection($alerts);
    }

    public function store(StoreGameAlertRequest $request): JsonResponse
    {
        $user = $request->user();

        $alert = $user->gameAlerts()->create([
            'language' => $request->enum('language', Locale::class),
            'name' => filled($request->validated('name')) ? trim((string) $request->validated('name')) : null,
            'filters' => $request->alertFilters(),
            'timezone' => $request->resolvedTimeZoneName(),
            'utc_offset' => (int) ($request->validated('utc_offset') ?? 0),
            'is_active' => true,
        ]);

        $this->attachWordGroupNames(new EloquentCollection([$alert]), $user);

        return (new GameAlertResource($alert))->response()->setStatusCode(201);
    }

    public function update(UpdateGameAlertRequest $request, GameAlert $gameAlert): GameAlertResource
    {
        $validated = $request->validated();
        if (array_key_exists('name', $validated)) {
            $validated['name'] = filled($validated['name']) ? trim((string) $validated['name']) : null;
        }

        $gameAlert->update($validated);
        $this->attachWordGroupNames(new EloquentCollection([$gameAlert]), $request->user());

        return new GameAlertResource($gameAlert);
    }

    public function destroy(Request $request, GameAlert $gameAlert): Response
    {
        if (! $request->user()->is($gameAlert->user)) {
            abort(403);
        }

        $gameAlert->delete();

        return response()->noContent();
    }

    /**
     * Loads the visible word group names referenced across the alerts in one query.
     *
     * @param  EloquentCollection<int, GameAlert>  $alerts
     */
    private function attachWordGroupNames(EloquentCollection $alerts, User $user): void
    {
        $groupIds = $alerts
            ->flatMap(fn (GameAlert $alert): array => $alert->filters['word_groups'] ?? [])
            ->unique()
            ->values()
            ->all();

        if ($groupIds === []) {
            return;
        }

        $names = WordGroup::query()
            ->visibleTo($user)
            ->whereKey($groupIds)
            ->pluck('name', 'id')
            ->all();

        foreach ($alerts as $alert) {
            $alert->setAttribute('word_group_names', $names);
        }
    }
}
