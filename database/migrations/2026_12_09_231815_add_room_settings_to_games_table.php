<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The settings of the room of a game played on Gribouille, chosen with its rules and copied by its room when it
     * opens: how long a turn lasts, how many words the drawer picks from, how many letters are revealed, and whether
     * the name of the word's group is shown as a hint.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedSmallInteger('turn_seconds')->default(80)->after('shuffles_words');
            $table->unsignedTinyInteger('word_choices')->default(3)->after('turn_seconds');
            $table->unsignedTinyInteger('revealed_letters')->default(2)->after('word_choices');
            $table->boolean('shows_word_group')->default(false)->after('revealed_letters');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['turn_seconds', 'word_choices', 'revealed_letters', 'shows_word_group']);
        });
    }
};
