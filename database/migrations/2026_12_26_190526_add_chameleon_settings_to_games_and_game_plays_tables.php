<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Chameleon mode settings to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('chameleon_grid_size')->default(16)->after('intercept_guessing_seconds');
            $table->unsignedTinyInteger('chameleon_clue_laps')->default(1)->after('chameleon_grid_size');
            $table->unsignedSmallInteger('chameleon_clue_seconds')->nullable()->default(45)->after('chameleon_clue_laps');
            $table->unsignedSmallInteger('chameleon_voting_seconds')->nullable()->default(60)->after('chameleon_clue_seconds');
            $table->unsignedSmallInteger('chameleon_guessing_seconds')->nullable()->default(30)->after('chameleon_voting_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('chameleon_grid_size')->default(16)->after('intercept_guessing_seconds');
            $table->unsignedTinyInteger('chameleon_clue_laps')->default(1)->after('chameleon_grid_size');
            $table->unsignedSmallInteger('chameleon_clue_seconds')->nullable()->default(45)->after('chameleon_clue_laps');
            $table->unsignedSmallInteger('chameleon_voting_seconds')->nullable()->default(60)->after('chameleon_clue_seconds');
            $table->unsignedSmallInteger('chameleon_guessing_seconds')->nullable()->default(30)->after('chameleon_voting_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn([
                'chameleon_grid_size',
                'chameleon_clue_laps',
                'chameleon_clue_seconds',
                'chameleon_voting_seconds',
                'chameleon_guessing_seconds',
            ]);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'chameleon_grid_size',
                'chameleon_clue_laps',
                'chameleon_clue_seconds',
                'chameleon_voting_seconds',
                'chameleon_guessing_seconds',
            ]);
        });
    }
};
