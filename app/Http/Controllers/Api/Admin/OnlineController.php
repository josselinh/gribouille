<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Active sessions on the site over the last 5 minutes, for the administration "Online" tab.
 */
class OnlineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $type = $request->string('type', 'all')->toString();
        $activeSince = now()->subMinutes(5)->getTimestamp();
        $sessionTable = config('session.table', 'sessions');

        $paginator = DB::table($sessionTable)
            ->leftJoin('users', 'users.id', '=', "{$sessionTable}.user_id")
            ->where("{$sessionTable}.last_activity", '>=', $activeSince)
            ->when($type === 'users', fn ($query) => $query->whereNotNull("{$sessionTable}.user_id"))
            ->when($type === 'guests', fn ($query) => $query->whereNull("{$sessionTable}.user_id"))
            ->select([
                "{$sessionTable}.id as session_id",
                "{$sessionTable}.ip_address",
                "{$sessionTable}.user_agent",
                "{$sessionTable}.last_activity",
                'users.id as user_id',
                'users.name as user_name',
                'users.email as user_email',
                'users.role as user_role',
            ])
            ->orderByDesc("{$sessionTable}.last_activity")
            ->paginate(25)
            ->withQueryString()
            ->through(fn (object $row): array => [
                'id' => $row->session_id,
                'user' => $row->user_id ? [
                    'id' => $row->user_id,
                    'name' => $row->user_name,
                    'email' => $row->user_email,
                    'role' => $row->user_role,
                ] : null,
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'last_activity' => Carbon::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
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
