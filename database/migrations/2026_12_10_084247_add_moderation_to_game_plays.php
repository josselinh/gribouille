<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The players excluded from a room (`excluded_at`), by its organizer or by a vote of the others
     * (`game_play_exclusion_votes`: who votes to exclude whom).
     */
    public function up(): void
    {
        Schema::table('game_play_participants', function (Blueprint $table) {
            $table->timestamp('excluded_at')->nullable()->after('last_seen_at');
        });

        Schema::create('game_play_exclusion_votes', function (Blueprint $table) {
            $table->foreignUuid('game_play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('voter_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_play_id', 'user_id', 'voter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_play_exclusion_votes');
        Schema::table('game_play_participants', function (Blueprint $table) {
            $table->dropColumn('excluded_at');
        });
    }
};
