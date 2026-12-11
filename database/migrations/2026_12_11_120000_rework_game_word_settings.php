<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The words of a game are no longer drawn at random (`draw_count`); the room can always show the first letter of
     * the word (the setting, kept by the room and by each turn), and no choice at all is offered to the drawer when
     * `word_choices` is 0.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('draw_count');
            $table->boolean('shows_first_letter')->default(false)->after('revealed_letters');
        });
        Schema::table('game_plays', function (Blueprint $table) {
            $table->boolean('shows_first_letter')->default(false)->after('revealed_letters');
        });
        Schema::table('game_turns', function (Blueprint $table) {
            $table->unsignedSmallInteger('first_letter_position')->nullable()->after('revealed_count');
        });
    }

    public function down(): void
    {
        Schema::table('game_turns', function (Blueprint $table) {
            $table->dropColumn('first_letter_position');
        });
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn('shows_first_letter');
        });
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('shows_first_letter');
            $table->unsignedInteger('draw_count')->nullable()->after('max_characters');
        });
    }
};
