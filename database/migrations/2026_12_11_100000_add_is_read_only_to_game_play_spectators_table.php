<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the spectator watches the room read-only (`/games/{id}/tv`): they cannot comment.
     */
    public function up(): void
    {
        Schema::table('game_play_spectators', function (Blueprint $table) {
            $table->boolean('is_read_only')->default(false)->after('excluded_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_play_spectators', function (Blueprint $table) {
            $table->dropColumn('is_read_only');
        });
    }
};
