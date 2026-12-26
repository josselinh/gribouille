<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Intercept mode settings to `games` and `game_plays`, team scores to `game_plays`, and team membership to
     * `game_play_participants`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('intercept_rounds')->default(3)->after('guessing_seconds');
            $table->unsignedTinyInteger('intercept_clues_count')->default(3)->after('intercept_rounds');
            $table->unsignedTinyInteger('intercept_max_guesses')->default(3)->after('intercept_clues_count');
            $table->string('intercept_clue_reveal_mode', 20)->default('one_by_one')->after('intercept_max_guesses');
            $table->unsignedTinyInteger('intercept_guessers_per_team')->default(1)->after('intercept_clue_reveal_mode');
            $table->unsignedSmallInteger('intercept_choosing_seconds')->nullable()->default(30)->after('intercept_guessers_per_team');
            $table->unsignedSmallInteger('intercept_writing_seconds')->nullable()->default(120)->after('intercept_choosing_seconds');
            $table->unsignedSmallInteger('intercept_comparing_seconds')->nullable()->default(60)->after('intercept_writing_seconds');
            $table->unsignedSmallInteger('intercept_guessing_seconds')->nullable()->default(60)->after('intercept_comparing_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('intercept_rounds')->default(3)->after('guessing_seconds');
            $table->unsignedTinyInteger('intercept_clues_count')->default(3)->after('intercept_rounds');
            $table->unsignedTinyInteger('intercept_max_guesses')->default(3)->after('intercept_clues_count');
            $table->string('intercept_clue_reveal_mode', 20)->default('one_by_one')->after('intercept_max_guesses');
            $table->unsignedTinyInteger('intercept_guessers_per_team')->default(1)->after('intercept_clue_reveal_mode');
            $table->unsignedSmallInteger('intercept_choosing_seconds')->nullable()->default(30)->after('intercept_guessers_per_team');
            $table->unsignedSmallInteger('intercept_writing_seconds')->nullable()->default(120)->after('intercept_choosing_seconds');
            $table->unsignedSmallInteger('intercept_comparing_seconds')->nullable()->default(60)->after('intercept_writing_seconds');
            $table->unsignedSmallInteger('intercept_guessing_seconds')->nullable()->default(60)->after('intercept_comparing_seconds');
            $table->unsignedInteger('team_a_score')->default(0)->after('intercept_guessing_seconds');
            $table->unsignedInteger('team_b_score')->default(0)->after('team_a_score');
        });

        Schema::table('game_play_participants', function (Blueprint $table) {
            $table->string('team', 1)->nullable()->after('turn_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_play_participants', function (Blueprint $table) {
            $table->dropColumn('team');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn([
                'intercept_rounds',
                'intercept_clues_count',
                'intercept_max_guesses',
                'intercept_clue_reveal_mode',
                'intercept_guessers_per_team',
                'intercept_choosing_seconds',
                'intercept_writing_seconds',
                'intercept_comparing_seconds',
                'intercept_guessing_seconds',
                'team_a_score',
                'team_b_score',
            ]);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'intercept_rounds',
                'intercept_clues_count',
                'intercept_max_guesses',
                'intercept_clue_reveal_mode',
                'intercept_guessers_per_team',
                'intercept_choosing_seconds',
                'intercept_writing_seconds',
                'intercept_comparing_seconds',
                'intercept_guessing_seconds',
            ]);
        });
    }
};
