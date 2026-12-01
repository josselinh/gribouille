<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Games of Skribbl.io planned on a group or a collection (exactly one of the two), by a user who can see it.
     * Dates are stored in UTC; `timezone` is the organizer's, in which the game is presented. A game is deleted with
     * its group, its collection or its organizer.
     */
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('word_group_id')->nullable()->constrained('word_groups')->cascadeOnDelete();
            $table->foreignUuid('group_collection_id')->nullable()->constrained('group_collections')->cascadeOnDelete();
            $table->foreignUuid('organizer_id')->constrained('users')->cascadeOnDelete();
            $table->string('language', 8);
            $table->timestamp('scheduled_at');
            $table->timestamp('ends_at');
            $table->string('timezone', 64);
            $table->unsignedTinyInteger('capacity');
            $table->text('description')->nullable();
            $table->string('skribbl_url')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('rescheduled_to_id')->nullable()->constrained('games')->nullOnDelete();
            $table->timestamp('registrations_digest_sent_at')->nullable();
            $table->timestamps();

            $table->index(['language', 'scheduled_at']);
            $table->index(['organizer_id', 'ends_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
