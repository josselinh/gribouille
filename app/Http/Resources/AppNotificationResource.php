<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A notification of the app, with the current names of its item (`item_name`) and of the user who acted
 * (`actor_name`, null once their account is deleted), set by NotificationController. The item is left out when
 * the notification must not name it (a refused request sent from a collection).
 *
 * @mixin DatabaseNotification
 */
class AppNotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: string, type: string, actor: ?array{id: string, name: string}, item: ?array{kind: string, id: string, name: string}, purpose: ?string, accepted: ?bool, share_type: ?string, read_at: ?string, created_at: ?string}
     */
    public function toArray(Request $request): array
    {
        $data = $this->data;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'actor' => $this->actor_name === null ? null : ['id' => $data['actor_id'], 'name' => $this->actor_name],
            'item' => ($data['hides_item'] ?? false) ? null : ['kind' => $data['kind'], 'id' => $data['item_id'], 'name' => $this->item_name],
            'purpose' => $data['purpose'] ?? null,
            'accepted' => $data['accepted'] ?? null,
            'share_type' => $data['share_type'] ?? null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
