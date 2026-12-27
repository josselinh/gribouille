<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Spygrid mode settings to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('spygrid_grid_size')->default(25)->after('mimic_guessing_seconds');
            $table->unsignedSmallInteger('spygrid_clue_seconds')->nullable()->default(90)->after('spygrid_grid_size');
            $table->unsignedSmallInteger('spygrid_guessing_seconds')->nullable()->default(120)->after('spygrid_clue_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('spygrid_grid_size')->default(25)->after('mimic_guessing_seconds');
            $table->unsignedSmallInteger('spygrid_clue_seconds')->nullable()->default(90)->after('spygrid_grid_size');
            $table->unsignedSmallInteger('spygrid_guessing_seconds')->nullable()->default(120)->after('spygrid_clue_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn([
                'spygrid_grid_size',
                'spygrid_clue_seconds',
                'spygrid_guessing_seconds',
            ]);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'spygrid_grid_size',
                'spygrid_clue_seconds',
                'spygrid_guessing_seconds',
            ]);
        });
    }
};
