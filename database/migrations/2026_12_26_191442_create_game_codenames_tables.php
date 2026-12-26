<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the Codenames rounds table.
     */
    public function up(): void
    {
        Schema::create('game_codenames_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 24);
            $table->string('starting_team', 1);
            $table->string('current_team', 1);
            $table->foreignUuid('team_a_spymaster_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('team_b_spymaster_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('cards');
            $table->string('current_clue_word', 60)->nullable();
            $table->unsignedTinyInteger('current_clue_count')->nullable();
            $table->unsignedTinyInteger('guesses_remaining')->nullable();
            $table->unsignedTinyInteger('guesses_made_this_turn')->default(0);
            $table->json('clue_history')->nullable();
            $table->string('winner_team', 1)->nullable();
            $table->string('outcome', 32)->nullable();
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('phase_ends_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_codenames_rounds');
    }
};
