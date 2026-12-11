<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A play no longer ends because its organizer is absent or a single player is left, but once its room is deserted
     * (both at once) after the estimated end of its game (`deserted_since`, `GamePlayEndReason::Deserted`).
     */
    public function up(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->renameColumn('alone_since', 'deserted_since');
        });

        DB::table('game_plays')->whereIn('end_reason', ['organizer_absent', 'alone'])->update(['end_reason' => 'deserted']);
    }

    /**
     * The plays ended deserted are told as ended alone.
     */
    public function down(): void
    {
        DB::table('game_plays')->where('end_reason', 'deserted')->update(['end_reason' => 'alone']);

        Schema::table('game_plays', function (Blueprint $table) {
            $table->renameColumn('deserted_since', 'alone_since');
        });
    }
};
