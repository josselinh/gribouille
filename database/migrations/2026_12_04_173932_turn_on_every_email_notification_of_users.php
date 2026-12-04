<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kinds of optional emails (`App\Enums\EmailNotification`) when every one of them became on by default.
     *
     * @var list<string>
     */
    private const array KINDS = [
        'word_group_access_requested',
        'group_collection_access_requested',
        'access_request_decided',
        'share_type_changed',
        'word_group_favorited',
        'group_collection_favorited',
        'game_registrations',
        'game_link_published',
        'game_cancelled',
        'game_reminders',
    ];

    /**
     * Every optional email is now sent unless the user turns it off: turns them all on for the existing accounts, but
     * those a user turned off themselves (stored as false, as they were all off by default).
     */
    public function up(): void
    {
        DB::table('users')->select(['id', 'email_notifications'])->orderBy('id')->each(function (object $user): void {
            $preferences = json_decode($user->email_notifications ?? '[]', true) ?: [];

            DB::table('users')->where('id', $user->id)->update([
                'email_notifications' => json_encode([...array_fill_keys(self::KINDS, true), ...$preferences]),
            ]);
        });
    }

    /**
     * Nothing to undo: which emails the users had turned on themselves is no longer known.
     */
    public function down(): void
    {
        //
    }
};
