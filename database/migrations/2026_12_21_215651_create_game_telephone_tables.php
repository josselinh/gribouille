<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the Telephone mode tables (`game_telephone_rounds`, `game_telephone_chains`, `game_telephone_steps`) and
     * allows drawing reports to reference a telephone step.
     */
    public function up(): void
    {
        Schema::create('game_telephone_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status');
            $table->unsignedTinyInteger('total_steps');
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->json('player_order');
            $table->timestamp('step_started_at')->nullable();
            $table->timestamp('step_ends_at')->nullable();
            $table->unsignedInteger('reveal_chain_index')->default(0);
            $table->unsignedTinyInteger('reveal_step_number')->default(0);
            $table->timestamp('reveal_advances_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['game_play_id', 'number']);
        });

        Schema::create('game_telephone_chains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_telephone_round_id')->constrained('game_telephone_rounds')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('word');
            $table->string('word_group_name')->nullable();
            $table->timestamps();

            $table->unique(['game_telephone_round_id', 'position']);
        });

        Schema::create('game_telephone_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_telephone_chain_id')->constrained('game_telephone_chains')->cascadeOnDelete();
            $table->unsignedTinyInteger('step_number');
            $table->string('kind');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description', 120)->nullable();
            $table->string('drawing_path')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->unique(['game_telephone_chain_id', 'step_number']);
            $table->index('author_id');
        });

        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->foreignUuid('game_telephone_step_id')->nullable()->after('game_guessing_turn_id')->constrained('game_telephone_steps')->nullOnDelete();
            $table->unique(['game_telephone_step_id', 'reporter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->dropForeign(['game_telephone_step_id']);
            $table->dropUnique(['game_telephone_step_id', 'reporter_id']);
            $table->dropColumn('game_telephone_step_id');
        });

        Schema::dropIfExists('game_telephone_steps');
        Schema::dropIfExists('game_telephone_chains');
        Schema::dropIfExists('game_telephone_rounds');
    }
};
