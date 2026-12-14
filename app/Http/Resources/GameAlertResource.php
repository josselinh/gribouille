<?php

namespace App\Http\Resources;

use App\Models\GameAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GameAlert
 */
class GameAlertResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, string> $wordGroupNames */
        $wordGroupNames = $this->resource->getAttribute('word_group_names') ?? [];
        $filters = $this->filters ?? [];

        $wordGroupsDetails = [];
        foreach ($filters['word_groups'] ?? [] as $groupId) {
            if (isset($wordGroupNames[$groupId])) {
                $wordGroupsDetails[] = [
                    'id' => $groupId,
                    'name' => $wordGroupNames[$groupId],
                ];
            }
        }

        return [
            'id' => $this->id,
            'language' => $this->language->value,
            'name' => $this->name,
            'filters' => $filters,
            'word_groups_details' => $wordGroupsDetails,
            'timezone' => $this->timezone,
            'utc_offset' => $this->utc_offset,
            'is_active' => $this->is_active,
            'last_matched_at' => $this->last_matched_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
