<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Chronological list of players and spectators excluded (kicked) from game rooms.
 */
class ExclusionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim($request->string('search', '')->toString());
        $kind = $request->string('kind', '')->toString();

        $playerExclusions = DB::table('game_play_participants')
            ->join('users', 'users.id', '=', 'game_play_participants.user_id')
            ->join('game_plays', 'game_plays.id', '=', 'game_play_participants.game_play_id')
            ->join('games', 'games.id', '=', 'game_plays.game_id')
            ->whereNotNull('game_play_participants.excluded_at')
            ->select([
                'users.id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'users.suspended_at as user_suspended_at',
                'games.id as game_id',
                'games.title as game_title',
                DB::raw("'player' as kind"),
                'game_play_participants.excluded_at',
                DB::raw('(select count(*) from game_play_exclusion_votes where game_play_exclusion_votes.game_play_id = game_play_participants.game_play_id and game_play_exclusion_votes.user_id = game_play_participants.user_id) as votes_count'),
            ]);

        $spectatorExclusions = DB::table('game_play_spectators')
            ->join('users', 'users.id', '=', 'game_play_spectators.user_id')
            ->join('game_plays', 'game_plays.id', '=', 'game_play_spectators.game_play_id')
            ->join('games', 'games.id', '=', 'game_plays.game_id')
            ->whereNotNull('game_play_spectators.excluded_at')
            ->select([
                'users.id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'users.suspended_at as user_suspended_at',
                'games.id as game_id',
                'games.title as game_title',
                DB::raw("'spectator' as kind"),
                'game_play_spectators.excluded_at',
                DB::raw('0 as votes_count'),
            ]);

        $unionQuery = $playerExclusions->unionAll($spectatorExclusions);

        $paginator = DB::query()
            ->fromSub($unionQuery, 'exclusions')
            ->when($kind === 'player' || $kind === 'spectator', fn ($query) => $query->where('kind', $kind))
            ->when($search !== '', function ($query) use ($search): void {
                $pattern = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($subQuery) use ($pattern): void {
                    $subQuery->where('user_name', 'like', $pattern)
                        ->orWhere('user_email', 'like', $pattern)
                        ->orWhere('game_title', 'like', $pattern);
                });
            })
            ->orderByDesc('excluded_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (object $row): array => [
                'user' => [
                    'id' => $row->user_id,
                    'name' => $row->user_name,
                    'email' => $row->user_email,
                    'suspended_at' => $row->user_suspended_at ? Carbon::parse($row->user_suspended_at)->toIso8601String() : null,
                ],
                'game' => [
                    'id' => $row->game_id,
                    'title' => $row->game_title,
                ],
                'kind' => $row->kind,
                'votes_count' => (int) $row->votes_count,
                'excluded_at' => Carbon::parse($row->excluded_at)->toIso8601String(),
            ]);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }
}
