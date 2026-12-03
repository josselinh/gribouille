<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Games can no longer be added to the favorites: the favorites, the notifications telling their organizers and the
     * choice of receiving those by email go away.
     */
    public function up(): void
    {
        DB::table('notifications')->where('type', 'App\Notifications\Games\GameFavorited')->delete();

        DB::table('users')->whereNotNull('email_notifications')->orderBy('id')->each(function (object $user): void {
            $emailNotifications = json_decode($user->email_notifications, true);
            if (is_array($emailNotifications) && array_key_exists('game_favorited', $emailNotifications)) {
                unset($emailNotifications['game_favorited']);
                DB::table('users')->where('id', $user->id)->update(['email_notifications' => json_encode($emailNotifications)]);
            }
        });

        Schema::dropIfExists('favorite_games');
    }

    public function down(): void
    {
        Schema::create('favorite_games', function (Blueprint $table) {
            $table->foreignUuid('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_id', 'user_id']);
        });
    }
};
