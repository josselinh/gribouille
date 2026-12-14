<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether only the organizer draws in a game's room on Gribouille (everyone else always guesses, and the
     * organizer scores no points).
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->boolean('only_organizer_draws')->default(false)->after('shows_word_group');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->boolean('only_organizer_draws')->default(false)->after('shows_word_group');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn('only_organizer_draws');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('only_organizer_draws');
        });
    }
};
