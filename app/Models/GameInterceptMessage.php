<?php

namespace App\Models;

use App\Enums\GameInterceptChatScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A private chat message sent within an Intercept team/role scope.
 *
 * @property string $id
 * @property string $game_intercept_round_id
 * @property GameInterceptChatScope $scope
 * @property ?string $user_id
 * @property string $user_name
 * @property string $text
 */
#[Fillable([
    'game_intercept_round_id',
    'scope',
    'user_id',
    'user_name',
    'text',
])]
class GameInterceptMessage extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => GameInterceptChatScope::class,
        ];
    }

    /**
     * @return BelongsTo<GameInterceptRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameInterceptRound::class, 'game_intercept_round_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
