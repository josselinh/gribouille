<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ends the games whose room ended before their planned end, as `GamePlay::end()` now does.
     */
    public function up(): void
    {
        DB::table('game_plays')
            ->join('games', 'games.id', '=', 'game_plays.game_id')
            ->whereNotNull('game_plays.ended_at')
            ->whereColumn('games.ends_at', '>', 'game_plays.ended_at')
            ->select(['games.id', 'game_plays.ended_at'])
            ->get()
            ->each(fn (object $row) => DB::table('games')->where('id', $row->id)->update(['ends_at' => $row->ended_at]));
    }

    /**
     * The planned ends are not kept: nothing to restore.
     */
    public function down(): void
    {
        //
    }
};
