<?php

namespace App\Http\Resources;

use App\Models\GameDrawingReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A reported drawing as seen in the administration moderation queue.
 *
 * @mixin GameDrawingReport
 */
class AdminReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'word' => $this->word,
            'drawing_url' => route('admin.reports.drawing', ['report' => $this->id]),
            'is_approved' => (bool) $this->is_approved,
            'has_turn' => $this->game_guessing_turn_id !== null || $this->game_telephone_step_id !== null || $this->game_impostor_round_id !== null,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'game' => $this->game ? [
                'id' => $this->game->id,
                'title' => $this->game->title,
            ] : null,
            'drawer' => $this->drawer ? [
                'id' => $this->drawer->id,
                'name' => $this->drawer->name,
                'email' => $this->drawer->email,
                'suspended_at' => $this->drawer->suspended_at?->toIso8601String(),
            ] : null,
            'reporter' => $this->reporter ? [
                'id' => $this->reporter->id,
                'name' => $this->reporter->name,
            ] : null,
            'reviewer' => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'name' => $this->reviewer->name,
            ] : null,
        ];
    }
}
