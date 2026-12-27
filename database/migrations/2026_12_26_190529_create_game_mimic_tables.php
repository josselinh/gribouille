<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates Mimic mode tables (`game_mimic_rounds`, `game_mimic_clues`, `game_mimic_votes`).
     */
    public function up(): void
    {
        Schema::create('game_mimic_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 24);
            $table->json('grid_words');
            $table->unsignedTinyInteger('secret_word_index');
            $table->foreignUuid('mimic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('player_ids');
            $table->unsignedTinyInteger('total_laps')->default(1);
            $table->unsignedTinyInteger('current_lap')->default(1);
            $table->unsignedInteger('current_turn_index')->default(0);
            $table->unsignedTinyInteger('mimic_guess_index')->nullable();
            $table->string('outcome', 32)->nullable();
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('phase_ends_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });

        Schema::create('game_mimic_clues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_mimic_round_id')->constrained('game_mimic_rounds')->cascadeOnDelete();
            $table->unsignedTinyInteger('lap');
            $table->unsignedInteger('turn_index');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 60);
            $table->timestamps();

            $table->unique(['game_mimic_round_id', 'lap', 'turn_index'], 'mimic_clues_round_lap_turn_unique');
        });

        Schema::create('game_mimic_votes', function (Blueprint $table) {
            $table->foreignUuid('game_mimic_round_id')->constrained('game_mimic_rounds')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('accused_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_mimic_round_id', 'voter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_mimic_votes');
        Schema::dropIfExists('game_mimic_clues');
        Schema::dropIfExists('game_mimic_rounds');
    }
};
