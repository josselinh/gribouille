<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Renames the guessing mode tables (`game_turns` -> `game_guessing_turns`, `game_turn_guesses` ->
     * `game_guessing_turn_guesses`) and their foreign keys for symmetry with other game modes.
     */
    public function up(): void
    {
        Schema::table('game_turn_guesses', function (Blueprint $table) {
            $table->dropForeign(['game_turn_id']);
            $table->dropPrimary(['game_turn_id', 'user_id']);
            $table->renameColumn('game_turn_id', 'game_guessing_turn_id');
            $table->primary(['game_guessing_turn_id', 'user_id']);
        });

        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->dropForeign(['game_turn_id']);
            $table->dropUnique(['game_turn_id', 'reporter_id']);
            $table->renameColumn('game_turn_id', 'game_guessing_turn_id');
        });

        Schema::rename('game_turns', 'game_guessing_turns');
        Schema::rename('game_turn_guesses', 'game_guessing_turn_guesses');

        Schema::table('game_guessing_turn_guesses', function (Blueprint $table) {
            $table->foreign('game_guessing_turn_id')->references('id')->on('game_guessing_turns')->cascadeOnDelete();
        });

        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->foreign('game_guessing_turn_id')->references('id')->on('game_guessing_turns')->nullOnDelete();
            $table->unique(['game_guessing_turn_id', 'reporter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->dropForeign(['game_guessing_turn_id']);
            $table->dropUnique(['game_guessing_turn_id', 'reporter_id']);
            $table->renameColumn('game_guessing_turn_id', 'game_turn_id');
        });

        Schema::table('game_guessing_turn_guesses', function (Blueprint $table) {
            $table->dropForeign(['game_guessing_turn_id']);
            $table->dropPrimary(['game_guessing_turn_id', 'user_id']);
            $table->renameColumn('game_guessing_turn_id', 'game_turn_id');
            $table->primary(['game_turn_id', 'user_id']);
        });

        Schema::rename('game_guessing_turns', 'game_turns');
        Schema::rename('game_guessing_turn_guesses', 'game_turn_guesses');

        Schema::table('game_turn_guesses', function (Blueprint $table) {
            $table->foreign('game_turn_id')->references('id')->on('game_turns')->cascadeOnDelete();
        });

        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->foreign('game_turn_id')->references('id')->on('game_turns')->nullOnDelete();
            $table->unique(['game_turn_id', 'reporter_id']);
        });
    }
};
