<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates Chameleon mode tables (`game_chameleon_rounds`, `game_chameleon_clues`, `game_chameleon_votes`).
     */
    public function up(): void
    {
        Schema::create('game_chameleon_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 24);
            $table->json('grid_words');
            $table->unsignedTinyInteger('secret_word_index');
            $table->foreignUuid('chameleon_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('player_ids');
            $table->unsignedTinyInteger('total_laps')->default(1);
            $table->unsignedTinyInteger('current_lap')->default(1);
            $table->unsignedInteger('current_turn_index')->default(0);
            $table->unsignedTinyInteger('chameleon_guess_index')->nullable();
            $table->string('outcome', 32)->nullable();
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('phase_ends_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });

        Schema::create('game_chameleon_clues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_chameleon_round_id')->constrained('game_chameleon_rounds')->cascadeOnDelete();
            $table->unsignedTinyInteger('lap');
            $table->unsignedInteger('turn_index');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 60);
            $table->timestamps();

            $table->unique(['game_chameleon_round_id', 'lap', 'turn_index'], 'chameleon_clues_round_lap_turn_unique');
        });

        Schema::create('game_chameleon_votes', function (Blueprint $table) {
            $table->foreignUuid('game_chameleon_round_id')->constrained('game_chameleon_rounds')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('accused_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_chameleon_round_id', 'voter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_chameleon_votes');
        Schema::dropIfExists('game_chameleon_clues');
        Schema::dropIfExists('game_chameleon_rounds');
    }
};
