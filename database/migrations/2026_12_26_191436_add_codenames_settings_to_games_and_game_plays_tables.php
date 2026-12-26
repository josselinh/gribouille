<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Codenames mode settings to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('codenames_grid_size')->default(25)->after('chameleon_guessing_seconds');
            $table->unsignedSmallInteger('codenames_clue_seconds')->nullable()->default(90)->after('codenames_grid_size');
            $table->unsignedSmallInteger('codenames_guessing_seconds')->nullable()->default(120)->after('codenames_clue_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('codenames_grid_size')->default(25)->after('chameleon_guessing_seconds');
            $table->unsignedSmallInteger('codenames_clue_seconds')->nullable()->default(90)->after('codenames_grid_size');
            $table->unsignedSmallInteger('codenames_guessing_seconds')->nullable()->default(120)->after('codenames_clue_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn([
                'codenames_grid_size',
                'codenames_clue_seconds',
                'codenames_guessing_seconds',
            ]);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'codenames_grid_size',
                'codenames_clue_seconds',
                'codenames_guessing_seconds',
            ]);
        });
    }
};
