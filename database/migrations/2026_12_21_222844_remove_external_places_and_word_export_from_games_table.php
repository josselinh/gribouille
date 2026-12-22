<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Removes external game locations (Skribbl.io, other sites), external room links, and external word export
     * settings now that games are played exclusively on Gribouille.
     */
    public function up(): void
    {
        DB::table('notifications')->whereIn('type', ['game_link_published', 'game_link_missing'])->delete();

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'location',
                'room_url',
                'word_separator',
                'max_characters',
                'shuffles_words',
                'opening_reminded_at',
                'link_missing_notified_at',
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('location', 16)->default('gribouille')->after('language');
            $table->string('room_url')->nullable()->after('location');
            $table->string('word_separator', 8)->default('comma')->after('room_url');
            $table->unsignedInteger('max_characters')->nullable()->after('word_separator');
            $table->boolean('shuffles_words')->default(true)->after('removes_duplicates');
            $table->timestamp('opening_reminded_at')->nullable()->after('ended_at');
            $table->timestamp('link_missing_notified_at')->nullable()->after('opening_reminded_at');
        });
    }
};
