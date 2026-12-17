<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Locale;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Global platform statistics shown on the administration dashboard.
 */
class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $now = now();
        $activeSince = $now->copy()->subMinutes(5)->getTimestamp();
        $sessionTable = config('session.table', 'sessions');

        return response()->json([
            'data' => [
                'online' => [
                    'users' => DB::table($sessionTable)
                        ->whereNotNull('user_id')
                        ->where('last_activity', '>=', $activeSince)
                        ->distinct('user_id')
                        ->count('user_id'),
                    'guests' => DB::table($sessionTable)
                        ->whereNull('user_id')
                        ->where('last_activity', '>=', $activeSince)
                        ->count(),
                ],
                'users' => [
                    'total' => User::query()->count(),
                    'verified' => User::query()->whereNotNull('email_verified_at')->count(),
                    'admins' => User::query()->where('role', Role::Admin)->count(),
                    'moderators' => User::query()->where('role', Role::Moderator)->count(),
                    'last_30_days' => User::query()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
                ],
                'word_groups' => [
                    'total' => WordGroup::query()->count(),
                    'public' => WordGroup::query()->where('visibility', Visibility::Public)->count(),
                ],
                'group_collections' => [
                    'total' => GroupCollection::query()->count(),
                    'public' => GroupCollection::query()->where('visibility', Visibility::Public)->count(),
                ],
                'games' => [
                    'total' => Game::query()->count(),
                    'upcoming' => Game::query()
                        ->whereNull('cancelled_at')
                        ->whereNull('ended_at')
                        ->where('scheduled_at', '>', $now)
                        ->count(),
                    'ongoing' => Game::query()
                        ->whereNull('cancelled_at')
                        ->whereNull('ended_at')
                        ->where('scheduled_at', '<=', $now)
                        ->where('ends_at', '>', $now)
                        ->count(),
                ],
                'reports' => [
                    'total' => GameDrawingReport::query()->count(),
                    'pending' => GameDrawingReport::query()->whereNull('reviewed_at')->count(),
                ],
                'by_language' => collect(Locale::cases())->mapWithKeys(fn (Locale $locale): array => [
                    $locale->value => [
                        'word_groups' => WordGroup::query()->where('language', $locale)->count(),
                        'group_collections' => GroupCollection::query()->where('language', $locale)->count(),
                        'games' => Game::query()->where('language', $locale)->count(),
                    ],
                ])->all(),
            ],
        ]);
    }
}
