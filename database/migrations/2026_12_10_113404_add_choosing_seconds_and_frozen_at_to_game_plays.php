<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How long the drawer has to pick their word (`choosing_seconds`, a setting of the room chosen with the game and
     * copied by its room), and when the time of a room was frozen (`frozen_at`, in development only).
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedTinyInteger('choosing_seconds')->default(15)->after('turn_seconds');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->unsignedTinyInteger('choosing_seconds')->default(15)->after('turn_seconds');
            $table->timestamp('frozen_at')->nullable()->after('paused_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn(['choosing_seconds', 'frozen_at']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('choosing_seconds');
        });
    }
};
