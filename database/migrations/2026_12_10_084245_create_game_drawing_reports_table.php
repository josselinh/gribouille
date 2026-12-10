<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The drawings reported by the players of a room, each with the copy the reporter's device sent, kept apart from the
     * play (a deleted game, turn or account leaves its reports) for the moderation.
     */
    public function up(): void
    {
        Schema::create('game_drawing_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_id')->nullable()->constrained('games')->nullOnDelete();
            $table->foreignUuid('game_turn_id')->nullable()->constrained('game_turns')->nullOnDelete();
            $table->foreignUuid('drawer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('word');
            $table->string('drawing_path');
            $table->timestamps();

            $table->unique(['game_turn_id', 'reporter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_drawing_reports');
    }
};
