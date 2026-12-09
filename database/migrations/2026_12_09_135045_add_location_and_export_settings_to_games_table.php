<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a game is played (here, on Skribbl.io or elsewhere), the link of its room under a name that suits every place,
 * and how its words are exported. The games planned so far were all played on Skribbl.io, with its settings.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->renameColumn('skribbl_url', 'room_url');
            $table->string('location', 16)->default('skribbl')->after('language');
            $table->string('word_separator', 8)->default('comma')->after('location');
            $table->unsignedInteger('max_characters')->nullable()->after('word_separator');
            $table->unsignedInteger('draw_count')->nullable()->after('max_characters');
            $table->smallInteger('score_threshold')->nullable()->after('draw_count');
            $table->boolean('removes_duplicates')->default(true)->after('score_threshold');
            $table->boolean('shuffles_words')->default(true)->after('removes_duplicates');
        });

        DB::table('games')->update(['max_characters' => 20000, 'score_threshold' => -1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['location', 'word_separator', 'max_characters', 'draw_count', 'score_threshold', 'removes_duplicates', 'shuffles_words']);
            $table->renameColumn('room_url', 'skribbl_url');
        });
    }
};
