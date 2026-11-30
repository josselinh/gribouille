<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppNotificationResource;
use App\Listeners\PruneAppNotifications;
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
 * about a group or collection deleted since is deleted too, so that none leads nowhere.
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
     * Deletes the notifications whose group or collection no longer exists, and gives the other ones the
     * item's current name (`item_name`).
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return Collection<int, DatabaseNotification>
     */
    private function withExistingItems(Collection $notifications): Collection
    {
        $itemNames = [
            'word-groups' => WordGroup::query()->whereKey($this->itemIds($notifications, 'word-groups'))->pluck('name', 'id'),
            'group-collections' => GroupCollection::query()->whereKey($this->itemIds($notifications, 'group-collections'))->pluck('name', 'id'),
        ];

        [$existing, $missing] = $notifications->partition(
            fn (DatabaseNotification $notification) => isset($itemNames[$notification->data['kind'] ?? ''][$notification->data['item_id'] ?? '']),
        );
        if ($missing->isNotEmpty()) {
            DatabaseNotification::query()->whereKey($missing->modelKeys())->delete();
        }

        return $existing->each(fn (DatabaseNotification $notification) => $notification->setAttribute(
            'item_name',
            $itemNames[$notification->data['kind']][$notification->data['item_id']],
        ))->values();
    }

    /**
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return list<string>
     */
    private function itemIds(Collection $notifications, string $kind): array
    {
        return $notifications
            ->filter(fn (DatabaseNotification $notification) => ($notification->data['kind'] ?? null) === $kind)
            ->map(fn (DatabaseNotification $notification) => $notification->data['item_id'])
            ->unique()
            ->values()
            ->all();
    }
}
