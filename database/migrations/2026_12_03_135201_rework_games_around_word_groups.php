<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A game no longer belongs to a group or a collection: it has its own title and visibility, and the groups its words
     * come from. A private game is seen by the users who opened its share link (`game_viewers`). Games are no longer
     * suspended. The existing games are deleted, with their registrations, favorites and notifications.
     */
    public function up(): void
    {
        DB::table('notifications')->where('data->kind', 'games')->delete();
        DB::table('games')->update(['rescheduled_to_id' => null]);
        DB::table('games')->delete();

        Schema::table('games', function (Blueprint $table) {
            $table->dropConstrainedForeignId('word_group_id');
            $table->dropConstrainedForeignId('group_collection_id');
            $table->dropColumn('suspended_at');
            $table->string('title', 80)->after('organizer_id');
            $table->string('visibility', 16)->after('language');
            $table->string('share_token', 64)->nullable()->unique()->after('visibility');
        });

        Schema::create('game_word_group', function (Blueprint $table) {
            $table->foreignUuid('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignUuid('word_group_id')->constrained('word_groups')->cascadeOnDelete();

            $table->primary(['game_id', 'word_group_id']);
        });

        Schema::create('game_viewers', function (Blueprint $table) {
            $table->foreignUuid('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations: the games are deleted again, as they cannot be put back on a single group or collection.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_viewers');
        Schema::dropIfExists('game_word_group');

        DB::table('notifications')->where('data->kind', 'games')->delete();
        DB::table('games')->update(['rescheduled_to_id' => null]);
        DB::table('games')->delete();

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['title', 'visibility', 'share_token']);
            $table->foreignUuid('word_group_id')->nullable()->after('id')->constrained('word_groups')->cascadeOnDelete();
            $table->foreignUuid('group_collection_id')->nullable()->after('word_group_id')->constrained('group_collections')->cascadeOnDelete();
            $table->timestamp('suspended_at')->nullable()->after('skribbl_url');
        });
    }
};
