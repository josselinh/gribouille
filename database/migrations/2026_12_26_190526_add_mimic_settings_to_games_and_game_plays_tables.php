<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Mimic mode settings to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('mimic_grid_size')->default(16)->after('intercept_guessing_seconds');
            $table->unsignedTinyInteger('mimic_clue_laps')->default(1)->after('mimic_grid_size');
            $table->unsignedSmallInteger('mimic_clue_seconds')->nullable()->default(45)->after('mimic_clue_laps');
            $table->unsignedSmallInteger('mimic_voting_seconds')->nullable()->default(60)->after('mimic_clue_seconds');
            $table->unsignedSmallInteger('mimic_guessing_seconds')->nullable()->default(30)->after('mimic_voting_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('mimic_grid_size')->default(16)->after('intercept_guessing_seconds');
            $table->unsignedTinyInteger('mimic_clue_laps')->default(1)->after('mimic_grid_size');
            $table->unsignedSmallInteger('mimic_clue_seconds')->nullable()->default(45)->after('mimic_clue_laps');
            $table->unsignedSmallInteger('mimic_voting_seconds')->nullable()->default(60)->after('mimic_clue_seconds');
            $table->unsignedSmallInteger('mimic_guessing_seconds')->nullable()->default(30)->after('mimic_voting_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn([
                'mimic_grid_size',
                'mimic_clue_laps',
                'mimic_clue_seconds',
                'mimic_voting_seconds',
                'mimic_guessing_seconds',
            ]);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'mimic_grid_size',
                'mimic_clue_laps',
                'mimic_clue_seconds',
                'mimic_voting_seconds',
                'mimic_guessing_seconds',
            ]);
        });
    }
};
