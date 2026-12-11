<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the play of a waiting room launches by itself, its organizer absent and two players connected (null
     * otherwise), so that the room counts down to it.
     */
    public function up(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->timestamp('launches_at')->nullable()->after('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn('launches_at');
        });
    }
};
