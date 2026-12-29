<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropColumn(['launches_at', 'deserted_since']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_plays', function (Blueprint $table) {
            $table->timestamp('launches_at')->nullable()->after('started_at');
            $table->timestamp('deserted_since')->nullable()->after('end_reason');
        });
    }
};
