<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the game mode column (`guessing` by default) to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('mode')->default('guessing')->after('location');
            $table->index('mode');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->string('mode')->default('guessing')->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn('mode');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex(['mode']);
            $table->dropColumn('mode');
        });
    }
};
