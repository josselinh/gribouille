<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The players registered for a game, its organizer included, with the reminders each one asked for (the day and
     * the hour before) and when they were sent. `digest_sent_at` tells whether the organizer's daily email already
     * named the player.
     */
    public function up(): void
    {
        Schema::create('game_registrations', function (Blueprint $table) {
            $table->foreignUuid('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('remind_day_before')->default(false);
            $table->boolean('remind_hour_before')->default(false);
            $table->timestamp('day_reminder_sent_at')->nullable();
            $table->timestamp('hour_reminder_sent_at')->nullable();
            $table->timestamp('digest_sent_at')->nullable();
            $table->timestamps();

            $table->primary(['game_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_registrations');
    }
};
