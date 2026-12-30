<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds `guess_vote_seconds` setting to `games` and `game_plays` for voting on the impostor's guess.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedSmallInteger('guess_vote_seconds')->default(30)->after('guessing_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedSmallInteger('guess_vote_seconds')->default(30)->after('guessing_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn('guess_vote_seconds');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('guess_vote_seconds');
        });
    }
};
