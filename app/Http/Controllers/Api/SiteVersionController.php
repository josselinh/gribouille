<?php

namespace App\Http\Controllers\Api;

use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The versions of the site, one per content language, each with the number of lists (groups and collections) the
 * current user can see in it, as the Explorer would find them: shown by the header's switcher, so that choosing a
 * version reads as choosing a catalogue.
 */
class SiteVersionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        /** @var array<string, int> $wordGroupsCounts */
        $wordGroupsCounts = WordGroup::query()->visibleTo($user)
            ->groupBy('language')
            ->selectRaw('language, count(*) as aggregate')
            ->pluck('aggregate', 'language')
            ->all();

        /** @var array<string, int> $groupCollectionsCounts */
        $groupCollectionsCounts = GroupCollection::query()->visibleTo($user)
            ->groupBy('language')
            ->selectRaw('language, count(*) as aggregate')
            ->pluck('aggregate', 'language')
            ->all();

        $versions = array_map(fn (Locale $language): array => [
            'language' => $language->value,
            'lists_count' => (int) ($wordGroupsCounts[$language->value] ?? 0) + (int) ($groupCollectionsCounts[$language->value] ?? 0),
        ], Locale::cases());

        return response()->json(['data' => $versions]);
    }
}
