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
        Schema::table('game_alerts', function (Blueprint $table): void {
            $table->dropColumn(['notify_in_app', 'notify_email']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('game_alerts', function (Blueprint $table): void {
            $table->boolean('notify_in_app')->default(true)->after('utc_offset');
            $table->boolean('notify_email')->default(false)->after('notify_in_app');
        });
    }
};
