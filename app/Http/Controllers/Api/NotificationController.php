<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppNotificationResource;
use App\Listeners\PruneAppNotifications;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The current user's notifications in the app (the bell of the header), most recent first. A notification
 * about a group, a collection or a game deleted since is deleted too, so that none leads nowhere; one telling that a
 * game was deleted names no item to lead to, and keeps the name it had.
 */
class NotificationController extends Controller
{
    /**
     * List the notifications, with the current names of their item and of the user who acted, and the number
     * of unread ones.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $notifications = $this->withExistingItems($request->user()->notifications()->limit(PruneAppNotifications::KEPT)->get());

        $actorNames = User::query()
            ->whereKey($notifications->map(fn (DatabaseNotification $notification) => $notification->data['actor_id'] ?? null)->filter()->unique())
            ->pluck('name', 'id');
        foreach ($notifications as $notification) {
            $notification->setAttribute('actor_name', $actorNames[$notification->data['actor_id'] ?? ''] ?? null);
        }

        return AppNotificationResource::collection($notifications)->additional([
            'meta' => ['unread_count' => $notifications->whereNull('read_at')->count()],
        ]);
    }

    /**
     * The number of unread notifications, asked regularly by the SPA.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $unread = $this->withExistingItems($request->user()->unreadNotifications()->limit(PruneAppNotifications::KEPT)->get());

        return response()->json(['data' => ['unread_count' => $unread->count()]]);
    }

    /**
     * Mark one of the current user's notifications as read.
     */
    public function markAsRead(Request $request, string $notification): Response
    {
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->noContent();
    }

    /**
     * Mark all of the current user's notifications as read.
     */
    public function markAllAsRead(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Deletes the notifications whose group, collection or game no longer exists, and gives the other ones the
     * item's current name (`item_name`; for a game, its title) and its language (`item_language`, which gives the version
     * of the site of its page). A notification naming no item (a deleted game) keeps the name it holds.
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return Collection<int, DatabaseNotification>
     */
    private function withExistingItems(Collection $notifications): Collection
    {
        $items = [
            'word-groups' => WordGroup::query()->whereKey($this->itemIds($notifications, 'word-groups'))->get(['id', 'name', 'language'])->keyBy('id'),
            'group-collections' => GroupCollection::query()->whereKey($this->itemIds($notifications, 'group-collections'))->get(['id', 'name', 'language'])->keyBy('id'),
            'games' => Game::query()->whereKey($this->itemIds($notifications, 'games'))->get(['id', 'title', 'language'])->keyBy('id'),
        ];

        [$existing, $missing] = $notifications->partition(
            fn (DatabaseNotification $notification) => ($notification->data['item_id'] ?? null) === null
                || isset($items[$notification->data['kind'] ?? ''][$notification->data['item_id']]),
        );
        if ($missing->isNotEmpty()) {
            DatabaseNotification::query()->whereKey($missing->modelKeys())->delete();
        }

        return $existing->each(function (DatabaseNotification $notification) use ($items): void {
            $item = $notification->data['item_id'] === null ? null : $items[$notification->data['kind']][$notification->data['item_id']];
            $notification->setAttribute('item_name', $item === null ? $notification->data['item_name'] ?? null : ($item instanceof Game ? $item->title : $item->name));
            $notification->setAttribute('item_language', $item?->language->value);
        })->values();
    }

    /**
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return list<string>
     */
    private function itemIds(Collection $notifications, string $kind): array
    {
        return $notifications
            ->filter(fn (DatabaseNotification $notification) => ($notification->data['kind'] ?? null) === $kind && ($notification->data['item_id'] ?? null) !== null)
            ->map(fn (DatabaseNotification $notification) => $notification->data['item_id'])
            ->unique()
            ->values()
            ->all();
    }
}
