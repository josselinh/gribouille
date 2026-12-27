<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates all Intercept mode tables.
     */
    public function up(): void
    {
        Schema::create('game_intercept_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->unsignedInteger('turn_number');
            $table->string('attacking_team', 1);
            $table->string('status', 32);
            $table->string('word')->nullable();
            $table->string('word_group_name')->nullable();
            $table->json('word_choices')->nullable();
            $table->json('word_choice_votes')->nullable();
            $table->json('clue_giver_ids');
            $table->json('guesser_ids');
            $table->json('defender_ids');
            $table->json('ready_user_ids')->nullable();
            $table->timestamp('attacking_clues_locked_at')->nullable();
            $table->timestamp('defending_clues_locked_at')->nullable();
            $table->unsignedTinyInteger('revealed_clues_count')->default(0);
            $table->unsignedTinyInteger('attempts_used')->default(0);
            $table->boolean('word_found')->default(false);
            $table->boolean('clean_sweep')->default(false);
            $table->unsignedInteger('attacking_points')->default(0);
            $table->unsignedInteger('defending_points')->default(0);
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('phase_ends_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });

        Schema::create('game_intercept_clues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_intercept_round_id')->constrained('game_intercept_rounds')->cascadeOnDelete();
            $table->string('team', 1);
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 60);
            $table->boolean('is_selected')->default(false);
            $table->unsignedTinyInteger('reveal_order')->nullable();
            $table->boolean('is_matched')->default(false);
            $table->timestamps();

            $table->index(['game_intercept_round_id', 'team'], 'intercept_clues_round_team_idx');
        });

        Schema::create('game_intercept_clue_votes', function (Blueprint $table) {
            $table->foreignUuid('game_intercept_clue_id')->constrained('game_intercept_clues')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_intercept_clue_id', 'voter_id']);
        });

        Schema::create('game_intercept_match_proposals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_intercept_round_id')->constrained('game_intercept_rounds')->cascadeOnDelete();
            $table->foreignUuid('attacking_clue_id')->constrained('game_intercept_clues')->cascadeOnDelete();
            $table->foreignUuid('defending_clue_id')->constrained('game_intercept_clues')->cascadeOnDelete();
            $table->foreignUuid('proposer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_accepted')->nullable();
            $table->timestamps();

            $table->unique(['game_intercept_round_id', 'attacking_clue_id', 'defending_clue_id'], 'intercept_match_unique_pair');
        });

        Schema::create('game_intercept_match_votes', function (Blueprint $table) {
            $table->foreignUuid('proposal_id')->constrained('game_intercept_match_proposals')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('accept');
            $table->timestamps();

            $table->primary(['proposal_id', 'voter_id']);
        });

        Schema::create('game_intercept_guesses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_intercept_round_id')->constrained('game_intercept_rounds')->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 100);
            $table->string('status', 20)->default('proposed');
            $table->timestamps();

            $table->index(['game_intercept_round_id', 'attempt_number'], 'intercept_guesses_round_attempt_idx');
        });

        Schema::create('game_intercept_guess_votes', function (Blueprint $table) {
            $table->foreignUuid('guess_id')->constrained('game_intercept_guesses')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['guess_id', 'voter_id']);
        });

        Schema::create('game_intercept_guess_validations', function (Blueprint $table) {
            $table->foreignUuid('guess_id')->constrained('game_intercept_guesses')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('accept');
            $table->timestamps();

            $table->primary(['guess_id', 'voter_id']);
        });

        Schema::create('game_intercept_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_intercept_round_id')->constrained('game_intercept_rounds')->cascadeOnDelete();
            $table->string('scope', 24);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 100);
            $table->string('text', 300);
            $table->timestamps();

            $table->index(['game_intercept_round_id', 'scope', 'created_at'], 'intercept_messages_round_scope_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_intercept_messages');
        Schema::dropIfExists('game_intercept_guess_validations');
        Schema::dropIfExists('game_intercept_guess_votes');
        Schema::dropIfExists('game_intercept_guesses');
        Schema::dropIfExists('game_intercept_match_votes');
        Schema::dropIfExists('game_intercept_match_proposals');
        Schema::dropIfExists('game_intercept_clue_votes');
        Schema::dropIfExists('game_intercept_clues');
        Schema::dropIfExists('game_intercept_rounds');
    }
};
