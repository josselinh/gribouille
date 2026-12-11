<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The emails of games before and after: the organizer's ones gathered, the others renamed.
     *
     * @var array<string, string>
     */
    private const array EMAILS = [
        'game_registrations' => 'game_organizing',
        'game_link_published' => 'game_joining',
        'game_cancelled' => 'game_changes',
    ];

    /**
     * A player asks for a single reminder before a game, the day before or the hour before (the day before when they
     * asked for both); its organizer is told once when its link is missing shortly before it, and once more of the
     * players who left it in the digest of its registrations. The games already past those moments count as told.
     */
    public function up(): void
    {
        Schema::table('game_registrations', function (Blueprint $table) {
            $table->string('reminder', 8)->nullable()->after('user_id');
        });
        DB::table('game_registrations')->where('remind_hour_before', true)->update(['reminder' => 'hour']);
        DB::table('game_registrations')->where('remind_day_before', true)->update(['reminder' => 'day']);
        Schema::table('game_registrations', function (Blueprint $table) {
            $table->dropColumn(['remind_day_before', 'remind_hour_before']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->timestamp('opening_reminded_at')->nullable()->after('overtime_notified_at');
            $table->timestamp('link_missing_notified_at')->nullable()->after('opening_reminded_at');
        });
        DB::table('games')->where('scheduled_at', '<=', now()->addMinutes(10))->update(['opening_reminded_at' => now()]);
        DB::table('games')->where('scheduled_at', '<=', now()->addHour())->update(['link_missing_notified_at' => now()]);

        Schema::create('game_departures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('game_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        $this->renameEmails(self::EMAILS, ['game_overtime']);
        DB::table('notifications')->whereIn('type', ['game_started', 'game_ended'])->delete();
    }

    public function down(): void
    {
        $this->renameEmails(array_flip(self::EMAILS), []);
        Schema::dropIfExists('game_departures');

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['opening_reminded_at', 'link_missing_notified_at']);
        });

        Schema::table('game_registrations', function (Blueprint $table) {
            $table->boolean('remind_day_before')->default(false)->after('user_id');
            $table->boolean('remind_hour_before')->default(false)->after('remind_day_before');
        });
        DB::table('game_registrations')->where('reminder', 'day')->update(['remind_day_before' => true]);
        DB::table('game_registrations')->where('reminder', 'hour')->update(['remind_hour_before' => true]);
        Schema::table('game_registrations', function (Blueprint $table) {
            $table->dropColumn('reminder');
        });
    }

    /**
     * Renames the keys of the users' email preferences, keeping their choices, and drops the given ones.
     *
     * @param  array<string, string>  $names
     * @param  list<string>  $dropped
     */
    private function renameEmails(array $names, array $dropped): void
    {
        DB::table('users')->whereNotNull('email_notifications')->orderBy('id')->each(function (object $user) use ($names, $dropped): void {
            $preferences = json_decode($user->email_notifications, true) ?: [];
            $renamed = [];
            foreach ($preferences as $key => $isWanted) {
                if (! in_array($key, $dropped, true)) {
                    $renamed[$names[$key] ?? $key] = $isWanted;
                }
            }
            DB::table('users')->where('id', $user->id)->update(['email_notifications' => json_encode($renamed)]);
        });
    }
};
