<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The end of a game is now an estimate (`ends_at`): it is over once its organizer ends it (`ended_at`), or some hours
     * after its estimated end. Its organizer is told once when it goes past its estimated end (`overtime_notified_at`).
     * The games already past their end stay over.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->timestamp('ended_at')->nullable()->after('ends_at');
            $table->timestamp('overtime_notified_at')->nullable()->after('ended_at');
        });

        DB::table('games')->where('ends_at', '<=', now())->update(['ended_at' => DB::raw('ends_at')]);
    }

    /**
     * Brings the end of the games ended earlier than estimated forward, as it was before.
     */
    public function down(): void
    {
        DB::table('games')->whereColumn('ended_at', '<', 'ends_at')->update(['ends_at' => DB::raw('ended_at')]);

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['ended_at', 'overtime_notified_at']);
        });
    }
};
