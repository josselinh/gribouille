<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Impostor mode settings to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('impostor_laps')->default(2)->after('max_chain_steps');
            $table->unsignedSmallInteger('voting_seconds')->default(60)->after('impostor_laps');
            $table->unsignedSmallInteger('guessing_seconds')->default(20)->after('voting_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('impostor_laps')->default(2)->after('max_chain_steps');
            $table->unsignedSmallInteger('voting_seconds')->default(60)->after('impostor_laps');
            $table->unsignedSmallInteger('guessing_seconds')->default(20)->after('voting_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn(['impostor_laps', 'voting_seconds', 'guessing_seconds']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['impostor_laps', 'voting_seconds', 'guessing_seconds']);
        });
    }
};
