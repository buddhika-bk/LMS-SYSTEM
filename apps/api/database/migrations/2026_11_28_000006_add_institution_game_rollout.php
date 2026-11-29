<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Report §21: enable the module gradually. NULL follows the global GAME_ENABLED setting; true/false overrides
 * it for one institution (set with `php artisan game:rollout`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->boolean('game_enabled')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('game_enabled'));
    }
};
