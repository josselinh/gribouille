<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the Impostor mode tables (`game_impostor_rounds`, `game_impostor_strokes`, `game_impostor_votes`) and
     * allows drawing reports to reference an impostor round.
     */
    public function up(): void
    {
        Schema::create('game_impostor_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status');
            $table->string('word');
            $table->string('word_group_name')->nullable();
            $table->foreignUuid('impostor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('total_laps')->default(2);
            $table->unsignedTinyInteger('current_lap')->default(1);
            $table->json('players');
            $table->unsignedInteger('current_turn_index')->default(0);
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('phase_ends_at')->nullable();
            $table->string('impostor_guess', 100)->nullable();
            $table->string('outcome')->nullable();
            $table->string('drawing_path')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });

        Schema::create('game_impostor_strokes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_impostor_round_id')->constrained('game_impostor_rounds')->cascadeOnDelete();
            $table->unsignedTinyInteger('lap');
            $table->unsignedInteger('turn_index');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('color', 16);
            $table->unsignedTinyInteger('size')->default(14);
            $table->json('points');
            $table->timestamps();

            $table->unique(['game_impostor_round_id', 'lap', 'turn_index'], 'game_impostor_strokes_round_lap_turn_unique');
        });

        Schema::create('game_impostor_votes', function (Blueprint $table) {
            $table->foreignUuid('game_impostor_round_id')->constrained('game_impostor_rounds')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('accused_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_impostor_round_id', 'voter_id']);
        });

        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->foreignUuid('game_impostor_round_id')->nullable()->after('game_telephone_step_id')->constrained('game_impostor_rounds')->nullOnDelete();
            $table->unique(['game_impostor_round_id', 'reporter_id'], 'game_drawing_reports_impostor_round_reporter_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->dropForeign(['game_impostor_round_id']);
            $table->dropUnique('game_drawing_reports_impostor_round_reporter_unique');
            $table->dropColumn('game_impostor_round_id');
        });

        Schema::dropIfExists('game_impostor_votes');
        Schema::dropIfExists('game_impostor_strokes');
        Schema::dropIfExists('game_impostor_rounds');
    }
};
