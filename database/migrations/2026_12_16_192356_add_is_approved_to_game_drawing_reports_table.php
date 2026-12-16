<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->boolean('is_approved')->default(false)->after('reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('game_drawing_reports', function (Blueprint $table) {
            $table->dropColumn('is_approved');
        });
    }
};
