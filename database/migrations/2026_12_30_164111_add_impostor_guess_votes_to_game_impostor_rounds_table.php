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
        Schema::table('game_impostor_rounds', function (Blueprint $table) {
            $table->json('impostor_guess_votes')->nullable()->after('impostor_guess');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_impostor_rounds', function (Blueprint $table) {
            $table->dropColumn('impostor_guess_votes');
        });
    }
};
