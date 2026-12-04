<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Makes the Christmas style the default, existing accounts included, whatever style they had.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('style')->default('christmas')->change();
        });

        DB::table('users')->update(['style' => 'christmas']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('style')->default('colorful')->change();
        });

        DB::table('users')->where('style', 'christmas')->update(['style' => 'colorful']);
    }
};
