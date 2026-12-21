<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds Telephone mode settings to `games` and `game_plays`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedSmallInteger('description_seconds')->default(30)->after('only_organizer_draws');
            $table->unsignedTinyInteger('max_chain_steps')->nullable()->default(6)->after('description_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedSmallInteger('description_seconds')->default(30)->after('only_organizer_draws');
            $table->unsignedTinyInteger('max_chain_steps')->nullable()->default(6)->after('description_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn(['description_seconds', 'max_chain_steps']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['description_seconds', 'max_chain_steps']);
        });
    }
};
