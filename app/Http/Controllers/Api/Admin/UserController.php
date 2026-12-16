<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Role;
use App\Events\UserSuspended;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Http\Requests\Admin\UpdateUserNameRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Resources\AdminUserDetailResource;
use App\Http\Resources\AdminUserResource;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administration endpoints for browsing and managing users.
 */
class UserController extends Controller
{
    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $search = $request->search();
        $role = $request->roleFilter();
        $verified = $request->verifiedFilter();

        $users = User::query()
            ->withCount(['wordGroups', 'groupCollections', 'organizedGames'])
            ->selectSub(
                DB::table('game_play_participants')
                    ->selectRaw('count(*)')
                    ->whereColumn('game_play_participants.user_id', 'users.id')
                    ->whereNotNull('game_play_participants.excluded_at'),
                'excluded_player_count',
            )
            ->selectSub(
                DB::table('game_play_spectators')
                    ->selectRaw('count(*)')
                    ->whereColumn('game_play_spectators.user_id', 'users.id')
                    ->whereNotNull('game_play_spectators.excluded_at'),
                'excluded_spectator_count',
            )
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function (Builder $subQuery) use ($pattern): void {
                    $subQuery->where('name', 'like', $pattern)
                        ->orWhere('email', 'like', $pattern);
                });
            })
            ->when($role !== null, fn (Builder $query) => $query->where('role', $role))
            ->when($verified === 'verified', fn (Builder $query) => $query->whereNotNull('email_verified_at'))
            ->when($verified === 'unverified', fn (Builder $query) => $query->whereNull('email_verified_at'))
            ->when($request->onlyExcluded(), function (Builder $query): void {
                $query->where(function (Builder $subQuery): void {
                    $subQuery->whereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('game_play_participants')
                            ->whereColumn('game_play_participants.user_id', 'users.id')
                            ->whereNotNull('game_play_participants.excluded_at');
                    })->orWhereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('game_play_spectators')
                            ->whereColumn('game_play_spectators.user_id', 'users.id')
                            ->whereNotNull('game_play_spectators.excluded_at');
                    });
                });
            })
            ->orderBy($request->sortColumn(), $request->sortDirection())
            ->orderBy('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return AdminUserResource::collection($users);
    }

    public function show(User $user): AdminUserDetailResource
    {
        $user->loadCount(['wordGroups', 'groupCollections', 'organizedGames', 'drawingReports'])
            ->load([
                'wordGroups' => fn ($query) => $query->latest()->limit(5),
                'groupCollections' => fn ($query) => $query->latest()->limit(5),
                'organizedGames' => fn ($query) => $query->latest('scheduled_at')->limit(5),
                'drawingReports' => fn ($query) => $query->latest()->limit(5),
            ]);

        $playerExclusions = DB::table('game_play_participants')
            ->join('game_plays', 'game_plays.id', '=', 'game_play_participants.game_play_id')
            ->join('games', 'games.id', '=', 'game_plays.game_id')
            ->where('game_play_participants.user_id', $user->id)
            ->whereNotNull('game_play_participants.excluded_at')
            ->select([
                'games.id as game_id',
                'games.title as game_title',
                DB::raw("'player' as kind"),
                'game_play_participants.excluded_at',
                DB::raw('(select count(*) from game_play_exclusion_votes where game_play_exclusion_votes.game_play_id = game_play_participants.game_play_id and game_play_exclusion_votes.user_id = game_play_participants.user_id) as votes_count'),
            ]);

        $spectatorExclusions = DB::table('game_play_spectators')
            ->join('game_plays', 'game_plays.id', '=', 'game_play_spectators.game_play_id')
            ->join('games', 'games.id', '=', 'game_plays.game_id')
            ->where('game_play_spectators.user_id', $user->id)
            ->whereNotNull('game_play_spectators.excluded_at')
            ->select([
                'games.id as game_id',
                'games.title as game_title',
                DB::raw("'spectator' as kind"),
                'game_play_spectators.excluded_at',
                DB::raw('0 as votes_count'),
            ]);

        $exclusionsQuery = $playerExclusions->unionAll($spectatorExclusions);

        $user->setAttribute('exclusions_count', DB::query()->fromSub($exclusionsQuery, 'exclusions')->count());
        $user->setAttribute(
            'recent_exclusions',
            DB::query()
                ->fromSub($exclusionsQuery, 'exclusions')
                ->orderByDesc('excluded_at')
                ->limit(10)
                ->get()
                ->map(fn (object $row): array => [
                    'game_id' => $row->game_id,
                    'game_title' => $row->game_title,
                    'kind' => $row->kind,
                    'votes_count' => (int) $row->votes_count,
                    'excluded_at' => Carbon::parse($row->excluded_at)->toIso8601String(),
                ])
                ->all(),
        );

        return new AdminUserDetailResource($user);
    }

    public function updateName(UpdateUserNameRequest $request, User $user): AdminUserDetailResource
    {
        $this->ensureModeratorCanManage($request->user(), $user);

        $user->forceFill(['name' => $request->userName()])->save();

        return $this->show($user);
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): AdminUserDetailResource
    {
        $nextRole = $request->role();

        if ($user->is($request->user()) && $nextRole !== $user->role) {
            throw ValidationException::withMessages([
                'role' => ['You cannot change your own role.'],
            ]);
        }

        $user->forceFill(['role' => $nextRole])->save();

        return $this->show($user);
    }

    public function suspend(SuspendUserRequest $request, User $user): AdminUserDetailResource
    {
        $this->ensureModeratorCanManage($request->user(), $user);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'user' => ['You cannot suspend your own account.'],
            ]);
        }

        if (! $user->isSuspended()) {
            DB::transaction(function () use ($request, $user): void {
                $user->forceFill([
                    'suspended_at' => now(),
                    'suspension_reason' => $request->reason(),
                    'remember_token' => null,
                ])->save();
                $user->tokens()->delete();
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table'))->where('user_id', $user->getKey())->delete();
                }
            });

            try {
                UserSuspended::dispatch($user->id, $user->suspensionMessage());
            } catch (\Throwable) {
                // An unreachable Reverb server must never block suspending a user.
            }
        }

        return $this->show($user);
    }

    public function unsuspend(Request $request, User $user): AdminUserDetailResource
    {
        $this->ensureModeratorCanManage($request->user(), $user);

        if ($user->isSuspended()) {
            $user->forceFill([
                'suspended_at' => null,
                'suspension_reason' => null,
            ])->save();
        }

        return $this->show($user);
    }

    private function ensureModeratorCanManage(User $actor, User $target): void
    {
        if ($actor->role === Role::Moderator && $target->role !== Role::User) {
            abort(403);
        }
    }

    public function destroy(Request $request, User $user): Response
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'user' => ['You cannot delete your own account from the admin panel.'],
            ]);
        }

        $user->organizedGames()->active()->get()
            ->each(fn (Game $game) => $game->notifyDeletion($user));

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->notifications()->delete();
            DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table'))->where('user_id', $user->getKey())->delete();
            }
            $user->delete();
        });

        return response()->noContent();
    }
}
