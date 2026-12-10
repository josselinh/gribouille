<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The users watching a room (`game_play_spectators`): when their screen last told the room they were there
     * (null once they left) and when its organizer excluded them, if they did.
     */
    public function up(): void
    {
        Schema::create('game_play_spectators', function (Blueprint $table) {
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('excluded_at')->nullable();
            $table->timestamps();

            $table->primary(['game_play_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_play_spectators');
    }
};
