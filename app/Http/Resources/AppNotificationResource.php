<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A notification of the app, with the current name and language of its item (`item_name`, `item_language`) and of the user who acted
 * (`actor_name`, null once their account is deleted), set by NotificationController. The item is left out when
 * the notification must not name it (a refused request sent from a collection). A notification about a game names it
 * by its group or collection (`item.kind` "games", `item.name` the item's name) and gives its date and time zone; one
 * telling that a game was deleted gives no `item.id`.
 *
 * @mixin DatabaseNotification
 */
class AppNotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->data;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'actor' => $this->actor_name === null ? null : ['id' => $data['actor_id'], 'name' => $this->actor_name],
            'item' => ($data['hides_item'] ?? false) ? null : ['kind' => $data['kind'], 'id' => $data['item_id'], 'name' => $this->item_name, 'language' => $this->item_language],
            'purpose' => $data['purpose'] ?? null,
            'accepted' => $data['accepted'] ?? null,
            'share_type' => $data['share_type'] ?? null,
            'game' => ($data['kind'] ?? null) === 'games' ? [
                'scheduled_at' => $data['scheduled_at'],
                'timezone' => $data['timezone'],
                'reminder' => $data['reminder'] ?? null,
                'rescheduled_to_id' => $data['rescheduled_to_id'] ?? null,
            ] : null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
