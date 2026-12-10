<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The room of a game played on Gribouille and its single play (`game_plays`, one per game): its settings, its
     * players and their points (`game_play_participants`, `last_seen_at` telling who is connected), the words it may
     * offer (`game_play_words`, copied when the room opens and deleted when the play ends), its turns
     * (`game_turns`, kept with their drawing for the gallery) and the players who found each word (`game_turn_guesses`).
     */
    public function up(): void
    {
        Schema::create('game_plays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_id')->unique()->constrained('games')->cascadeOnDelete();
            $table->string('status')->default('lobby');
            $table->unsignedSmallInteger('turn_seconds')->default(80);
            $table->unsignedTinyInteger('word_choices')->default(3);
            $table->unsignedTinyInteger('revealed_letters')->default(2);
            $table->boolean('shows_word_group')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason')->nullable();
            $table->timestamp('alone_since')->nullable();
            $table->timestamps();
        });

        Schema::create('game_play_participants', function (Blueprint $table) {
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('turn_order');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->primary(['game_play_id', 'user_id']);
        });

        Schema::create('game_play_words', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->string('name');
            $table->string('word_group_name')->nullable();
            $table->timestamp('offered_at')->nullable();

            $table->index(['game_play_id', 'offered_at']);
        });

        Schema::create('game_turns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignUuid('drawer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status');
            $table->json('choices')->nullable();
            $table->string('word')->nullable();
            $table->string('word_group_name')->nullable();
            $table->json('revealed_positions')->nullable();
            $table->unsignedTinyInteger('revealed_count')->default(0);
            $table->unsignedInteger('drawer_points')->default(0);
            $table->timestamp('choosing_ends_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason')->nullable();
            $table->string('drawing_path')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });

        Schema::create('game_turn_guesses', function (Blueprint $table) {
            $table->foreignUuid('game_turn_id')->constrained('game_turns')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('points');
            $table->timestamps();

            $table->primary(['game_turn_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_turn_guesses');
        Schema::dropIfExists('game_turns');
        Schema::dropIfExists('game_play_words');
        Schema::dropIfExists('game_play_participants');
        Schema::dropIfExists('game_plays');
    }
};
