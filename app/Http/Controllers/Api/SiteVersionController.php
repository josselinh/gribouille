<?php

namespace App\Http\Controllers\Api;

use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The versions of the site, one per content language, each with the number of groups the current user can see in it,
 * as the Explorer would find them, and of their words: shown by the header's switcher, so that choosing a version reads
 * as choosing a catalogue. Collections are left out, only gathering groups already counted.
 */
class SiteVersionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $counts = WordGroup::query()->visibleTo($request->user())
            ->leftJoin('words', 'words.word_group_id', '=', 'word_groups.id')
            ->groupBy('word_groups.language')
            ->selectRaw('word_groups.language, count(distinct word_groups.id) as word_groups_count, count(words.id) as words_count')
            ->toBase()
            ->get()
            ->keyBy('language');

        $versions = array_map(fn (Locale $language): array => [
            'language' => $language->value,
            'word_groups_count' => (int) ($counts[$language->value]->word_groups_count ?? 0),
            'words_count' => (int) ($counts[$language->value]->words_count ?? 0),
        ], Locale::cases());

        return response()->json(['data' => $versions]);
    }
}
