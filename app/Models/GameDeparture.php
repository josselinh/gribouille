<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player who left a game after its organizer was told of their registration (`game_departures`): named in the next
 * digest of its registrations (`SendGameRegistrationDigests`), then deleted. Without user once their account is
 * deleted.
 *
 * @property string $game_id
 * @property ?string $user_id
 */
class GameDeparture extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['user_id'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
