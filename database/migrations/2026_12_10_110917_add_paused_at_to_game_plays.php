<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the organizer paused the play (`paused_at`, null while it goes on).
     */
    public function up(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable()->after('alone_since');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn('paused_at');
        });
    }
};
